<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Servico\Vigencia;
use App\Models\Permissao;
use App\Models\PermissaoUsuario;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DelegarCapacidade
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly CatalogoPermissoes $catalogo,
    ) {}

    /** @return Collection<int, PermissaoUsuario> */
    public function listar(): Collection
    {
        return PermissaoUsuario::query()
            ->with(['usuario.pessoa', 'permissao', 'concedente.pessoa', 'revogador.pessoa'])
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }

    public function habilitada(): bool
    {
        return (bool) config('identidade.delegacoes_habilitadas', false);
    }

    /** @return list<string> */
    public function capacidadesPermitidas(): array
    {
        $this->catalogo->garantir();
        $permitidas = config('identidade.delegacoes_permitidas_d6', []);
        if (! is_array($permitidas) || ! $this->habilitada()) {
            return [];
        }

        return array_values(array_filter($permitidas, fn (mixed $c): bool => is_string($c)
            && ! in_array($c, Capacidades::NUNCA_DELEGAVEIS, true)
            && Permissao::query()->where('chave', $c)->exists()));
    }

    /** @return Collection<int, Permissao> */
    public function permissoesDisponiveis(): Collection
    {
        $this->catalogo->garantir();

        return Permissao::query()->whereIn('chave', $this->capacidadesPermitidas())->orderBy('id')->get();
    }

    /** @return Collection<int, Usuario> */
    public function destinatariosDisponiveis(): Collection
    {
        return Usuario::query()
            ->with('pessoa')
            ->where('ativo', true)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->orderBy('id')
            ->limit(500)
            ->get();
    }

    public function criar(
        int $usuarioId,
        string $permissaoChave,
        string $inicioCivil,
        string $terminoCivil,
        string $escopo,
        string $motivo,
        bool $confirmouCiencia,
        Usuario $ator,
    ): PermissaoUsuario {
        if (! $this->habilitada()) {
            throw new DelegacaoIndisponivelException('Delegação excepcional desabilitada por configuração operacional (D6).');
        }
        $permissaoChave = trim($permissaoChave);
        if (in_array($permissaoChave, Capacidades::NUNCA_DELEGAVEIS, true)) {
            throw new \InvalidArgumentException('Capacidade reservada a outro encargo/exclusividade ordinária não é delegável.');
        }
        if (! in_array($permissaoChave, $this->capacidadesPermitidas(), true)) {
            throw new \InvalidArgumentException('Capacidade inexistente ou não homologada para delegação (D6).');
        }
        $escopo = trim($escopo);
        $motivo = trim($motivo);
        if ($escopo === '' || ! in_array($escopo, Capacidades::ESCOPOS_DELEGAVEIS, true)) {
            throw new \InvalidArgumentException('Escopo inválido: somente o escopo fechado "leitura" está homologado (escrita delegada depende de D6).');
        }
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da delegação.');
        }
        if (! $confirmouCiencia) {
            throw new \InvalidArgumentException('Confirme ciência das consequências e do prazo da delegação.');
        }
        $inicio = trim($inicioCivil);
        $termino = trim($terminoCivil);
        if (! Vigencia::dataCivilValida($inicio) || ! Vigencia::dataCivilValida($termino)) {
            throw new \InvalidArgumentException('Informe datas civis válidas (AAAA-MM-DD) para início e término.');
        }
        if ($inicio > $termino) {
            throw new \InvalidArgumentException('O término deve ser igual ou posterior ao início.');
        }
        $inicioUtc = Vigencia::inicioCivil($inicio);
        $validadeUtc = Vigencia::terminoExclusivo($termino);

        return DB::transaction(function () use ($usuarioId, $permissaoChave, $inicioUtc, $validadeUtc, $escopo, $motivo, $ator): PermissaoUsuario {
            $ator = $this->exigirAutoridadeVigente($ator);
            if ($usuarioId === (int) $ator->getKey()) {
                throw new \InvalidArgumentException('Autodelegação não permitida (D6).');
            }
            if (! $this->capacidades->pode((int) $ator->pessoa_id, $permissaoChave)) {
                throw new \InvalidArgumentException('O concessor não detém a capacidade; delegação de exclusividade de outro encargo é negada.');
            }
            $destinatario = Usuario::query()->lockForUpdate()->find($usuarioId);
            $pessoaDestino = $destinatario instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($destinatario->pessoa_id) : null;
            if (! $destinatario instanceof Usuario || ! $pessoaDestino instanceof Pessoa || ! $destinatario->ativo || ! $pessoaDestino->ativo) {
                throw new \InvalidArgumentException('Destinatário inválido: exige conta pessoal ativa vinculada a pessoa ativa.');
            }
            $permissao = Permissao::query()->where('chave', $permissaoChave)->first();
            if (! $permissao instanceof Permissao) {
                throw new \InvalidArgumentException('Capacidade inexistente no catálogo fechado.');
            }

            $delegacao = new PermissaoUsuario;
            $delegacao->usuario_id = $destinatario->getKey();
            $delegacao->permissao_id = $permissao->getKey();
            $delegacao->concedida_por_usuario_id = $ator->getKey();
            $delegacao->escopo = mb_substr($escopo, 0, 200);
            $delegacao->inicio = $inicioUtc;
            $delegacao->validade = $validadeUtc;
            $delegacao->motivo = mb_substr($motivo, 0, 500);
            $delegacao->revisao = 1;
            $delegacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'delegacao.concedida',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'permissoes_usuario',
                'entidade_id' => (string) $delegacao->getKey(),
                'depois' => $this->redigir($delegacao, $permissaoChave),
            ]);

            return $delegacao->refresh();
        });
    }

    public function revogar(int $delegacaoId, string $motivo, Usuario $ator): PermissaoUsuario
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da revogação.');
        }

        return DB::transaction(function () use ($delegacaoId, $motivo, $ator): PermissaoUsuario {
            $ator = $this->exigirAutoridadeVigente($ator);
            $delegacao = PermissaoUsuario::query()->lockForUpdate()->find($delegacaoId);
            if (! $delegacao instanceof PermissaoUsuario) {
                throw new \InvalidArgumentException('Delegação inexistente.');
            }
            if ($delegacao->revogada_em !== null) {
                throw new \InvalidArgumentException('Delegação já revogada; conceder novamente é um novo registro legítimo.');
            }
            $permissao = Permissao::query()->find($delegacao->permissao_id);
            $chave = $permissao instanceof Permissao ? $permissao->chave : 'desconhecida';
            $antes = $this->redigir($delegacao, $chave);
            $delegacao->revogada_em = CarbonImmutable::now()->utc();
            $delegacao->revogada_por_usuario_id = $ator->getKey();
            $delegacao->motivo_revogacao = mb_substr($motivo, 0, 500);
            $delegacao->revisao = (int) $delegacao->revisao + 1;
            $delegacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'delegacao.revogada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'permissoes_usuario',
                'entidade_id' => (string) $delegacao->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($delegacao, $chave),
            ]);

            return $delegacao->refresh();
        });
    }

    /** @return array<string, mixed> */
    private function redigir(PermissaoUsuario $delegacao, string $chave): array
    {
        return [
            'usuario_id' => $delegacao->usuario_id,
            'permissao' => $chave,
            'concedida_por_usuario_id' => $delegacao->concedida_por_usuario_id,
            'escopo' => $delegacao->escopo,
            'inicio' => $this->comoUtc($delegacao->inicio)?->toIso8601String(),
            'validade' => $this->comoUtc($delegacao->validade)?->toIso8601String(),
            'motivo' => $delegacao->motivo,
            'revogada_em' => $this->comoUtc($delegacao->revogada_em)?->toIso8601String(),
            'revogada_por_usuario_id' => $delegacao->revogada_por_usuario_id,
            'motivo_revogacao' => $delegacao->motivo_revogacao,
            'revisao' => (int) $delegacao->revisao,
        ];
    }

    private function comoUtc(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }
        if ($valor === null || $valor === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->utc();
    }

    private function exigirAutoridadeVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id);
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }
}
