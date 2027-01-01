<?php

namespace App\Funcionalidades\Servico;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\DesignacaoServico;
use App\Models\Encargo;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DesignarTitular
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return Collection<int, DesignacaoServico> */
    public function listar(): Collection
    {
        return DesignacaoServico::query()->with(['pessoa', 'encargo', 'substitui.pessoa'])->orderByDesc('id')->get();
    }

    /**
     * Vagas derivadas: encargo sem designação ativa vigente no instante consultado (sem linha/pessoa VAGO).
     *
     * @return list<array{encargo: Encargo, titular: ?Pessoa, designacao: ?DesignacaoServico}>
     */
    public function vagas(?CarbonInterface $em = null): array
    {
        $agora = ($em ?? CarbonImmutable::now())->utc();
        $resultado = [];
        foreach (Encargo::query()->where('ativo', true)->orderBy('id')->get() as $encargo) {
            $vigente = DesignacaoServico::query()->with('pessoa')
                ->where('encargo_id', $encargo->id)
                ->where('status', 'ativo')
                ->where('inicio', '<=', $agora)
                ->where('termino', '>', $agora)
                ->orderByDesc('inicio')
                ->first();
            $resultado[] = [
                'encargo' => $encargo,
                'titular' => $vigente?->pessoa,
                'designacao' => $vigente,
            ];
        }

        return $resultado;
    }

    /** @param  array<string, mixed>  $dados */
    public function criar(array $dados, Usuario $ator): DesignacaoServico
    {
        [$inicio, $termino] = $this->periodo($dados['inicio'] ?? null, $dados['termino'] ?? null);
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        $decisao = trim((string) ($dados['decisao_ref'] ?? ''));
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da designação.');
        }
        if ($decisao === '') {
            throw new \InvalidArgumentException('Informe a referência institucional da designação.');
        }
        $pessoaId = filter_var($dados['pessoa_id'] ?? null, FILTER_VALIDATE_INT);
        $encargoId = filter_var($dados['encargo_id'] ?? null, FILTER_VALIDATE_INT);
        if ($pessoaId === false || $encargoId === false) {
            throw new \InvalidArgumentException('Selecione pessoa e encargo válidos.');
        }
        $substituiId = null;
        if (isset($dados['substitui_id']) && $dados['substitui_id'] !== '') {
            $substituiId = filter_var($dados['substitui_id'], FILTER_VALIDATE_INT);
            if ($substituiId === false) {
                throw new \InvalidArgumentException('Designação substituída inválida.');
            }
        }

        return DB::transaction(function () use ($pessoaId, $encargoId, $substituiId, $inicio, $termino, $motivo, $decisao, $ator): DesignacaoServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            $pessoa = Pessoa::query()->lockForUpdate()->find($pessoaId);
            if (! $pessoa instanceof Pessoa || ! $pessoa->ativo) {
                throw new \InvalidArgumentException('Pessoa inexistente ou inativa.');
            }
            $encargo = Encargo::query()->lockForUpdate()->find($encargoId);
            if (! $encargo instanceof Encargo || ! $encargo->ativo) {
                throw new \InvalidArgumentException('Encargo inexistente ou inativo no catálogo.');
            }
            if ($substituiId !== null) {
                $substituida = DesignacaoServico::query()->lockForUpdate()->find($substituiId);
                if (! $substituida instanceof DesignacaoServico || $substituida->encargo_id !== $encargo->getKey()) {
                    throw new \InvalidArgumentException('Designação substituída inválida para este encargo.');
                }
                $fimSubstituida = $this->comoUtc($substituida->termino);
                if ($substituida->status === 'ativo' && $fimSubstituida !== null && $fimSubstituida > $inicio) {
                    throw new ConflitoDesignacaoException('Substituição sobrepõe mandato ativo do substituído; encerre ou ajuste o período antes (D4: conflitos incertos são negados).');
                }
            }
            $this->garantirSemSobreposicao((int) $encargo->getKey(), $inicio, $termino, null);
            $this->garantirSemAcumuloMesa((int) $pessoa->getKey(), $encargo, $inicio, $termino, null);

            $designacao = new DesignacaoServico;
            $designacao->pessoa_id = $pessoa->getKey();
            $designacao->encargo_id = $encargo->getKey();
            $designacao->inicio = $inicio;
            $designacao->termino = $termino;
            $designacao->status = 'ativo';
            $designacao->motivo = mb_substr($motivo, 0, 500);
            $designacao->decisao_ref = mb_substr($decisao, 0, 200);
            $designacao->substitui_id = $substituiId;
            $designacao->revisao = 1;
            $designacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'designacao.criada',
                'justificativa' => mb_substr($decisao.' — '.$motivo, 0, 200),
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->getKey(),
                'depois' => $this->redigir($designacao),
            ]);

            return $designacao->refresh();
        });
    }

    /** @param  array<string, mixed>  $dados */
    public function atualizar(int $designacaoId, array $dados, int $revisaoEsperada, Usuario $ator): DesignacaoServico
    {
        [$inicio, $termino] = $this->periodo($dados['inicio'] ?? null, $dados['termino'] ?? null);
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        $decisao = trim((string) ($dados['decisao_ref'] ?? ''));
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da alteração.');
        }
        if ($decisao === '') {
            throw new \InvalidArgumentException('Informe a referência institucional da alteração.');
        }
        $status = (string) ($dados['status'] ?? '');
        if (! in_array($status, DesignacaoServico::STATUS, true)) {
            throw new \InvalidArgumentException('Status de designação inválido.');
        }

        return DB::transaction(function () use ($designacaoId, $inicio, $termino, $status, $motivo, $decisao, $revisaoEsperada, $ator): DesignacaoServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            $original = DesignacaoServico::query()->find($designacaoId);
            if (! $original instanceof DesignacaoServico) {
                throw new \InvalidArgumentException('Designação inexistente.');
            }
            // Ordem global de bloqueio: autoridade (usuário→pessoa→designações do ator) → pessoa alvo → encargo → designação alvo.
            Pessoa::query()->lockForUpdate()->find($original->pessoa_id);
            $encargo = Encargo::query()->lockForUpdate()->find($original->encargo_id);
            $designacao = DesignacaoServico::query()->lockForUpdate()->find($designacaoId);
            if (! $designacao instanceof DesignacaoServico) {
                throw new \InvalidArgumentException('Designação inexistente.');
            }
            if ((int) $designacao->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('A designação foi alterada por outra operação. Recarregue antes de salvar.');
            }
            if ($status !== $designacao->status) {
                throw new \InvalidArgumentException('Transição de estado usa o fluxo de encerramento (concluido/entregue/destituido).');
            }
            if ($status === 'ativo' && $encargo instanceof Encargo) {
                $this->garantirSemSobreposicao((int) $designacao->encargo_id, $inicio, $termino, (int) $designacao->getKey());
                $this->garantirSemAcumuloMesa((int) $designacao->pessoa_id, $encargo, $inicio, $termino, (int) $designacao->getKey());
            }

            $antes = $this->redigir($designacao);
            $designacao->inicio = $inicio;
            $designacao->termino = $termino;
            $designacao->motivo = mb_substr($motivo, 0, 500);
            $designacao->decisao_ref = mb_substr($decisao, 0, 200);
            $designacao->revisao = $revisaoEsperada + 1;
            $designacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'designacao.actualizada',
                'justificativa' => mb_substr($decisao.' — '.$motivo, 0, 200),
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($designacao),
            ]);

            return $designacao->refresh();
        });
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function periodo(mixed $inicioCivil, mixed $terminoCivil): array
    {
        $inicio = trim((string) $inicioCivil);
        $termino = trim((string) $terminoCivil);
        if (! Vigencia::dataCivilValida($inicio) || ! Vigencia::dataCivilValida($termino)) {
            throw new \InvalidArgumentException('Informe datas civis válidas (AAAA-MM-DD) para início e término.');
        }
        if ($inicio > $termino) {
            throw new \InvalidArgumentException('O término deve ser igual ou posterior ao início.');
        }

        return [Vigencia::inicioCivil($inicio), Vigencia::terminoExclusivo($termino)];
    }

    private function garantirSemSobreposicao(int $encargoId, CarbonInterface $inicio, CarbonInterface $termino, ?int $ignorarId): void
    {
        $consulta = DesignacaoServico::query()
            ->where('encargo_id', $encargoId)
            ->where('status', 'ativo')
            ->where('inicio', '<', $termino)
            ->where('termino', '>', $inicio);
        if ($ignorarId !== null) {
            $consulta->where('id', '!=', $ignorarId);
        }
        if ($consulta->exists()) {
            throw new ConflitoDesignacaoException('Já existe designação ativa em período sobreposto para este encargo.');
        }
    }

    /** D4 (01/01/2027): não acumular dois encargos da Mesa; Mesa + moderação e vários dias/mandatos de moderação são permitidos. */
    private function garantirSemAcumuloMesa(int $pessoaId, Encargo $encargo, CarbonInterface $inicio, CarbonInterface $termino, ?int $ignorarId): void
    {
        if ($encargo->tipo !== 'mesa') {
            return;
        }
        $consulta = DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<', $termino)
            ->where('termino', '>', $inicio)
            ->whereHas('encargo', fn ($q) => $q->where('tipo', 'mesa'));
        if ($ignorarId !== null) {
            $consulta->where('id', '!=', $ignorarId);
        }
        if ($consulta->exists()) {
            throw new ConflitoDesignacaoException('D4: não é permitido acumular dois encargos da Mesa no mesmo período; é permitido acumular um encargo da Mesa com moderação das reuniões.');
        }
    }

    /** @return array<string, mixed> */
    private function redigir(DesignacaoServico $designacao): array
    {
        return [
            'pessoa_id' => $designacao->pessoa_id,
            'encargo_id' => $designacao->encargo_id,
            'inicio' => $this->comoUtc($designacao->inicio)?->toIso8601String(),
            'termino' => $this->comoUtc($designacao->termino)?->toIso8601String(),
            'status' => $designacao->status,
            'encerrada_em' => $this->comoUtc($designacao->encerrada_em)?->toIso8601String(),
            'motivo' => $designacao->motivo,
            'decisao_ref' => $designacao->decisao_ref,
            'substitui_id' => $designacao->substitui_id,
            'revisao' => (int) $designacao->revisao,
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
