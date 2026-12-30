<?php

namespace App\Funcionalidades\Identidade;

use App\Models\DesignacaoServico;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManterPessoa
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly InvalidarAutenticacao $invalidacao,
        private readonly Capacidades $capacidades,
        private readonly ConfirmacaoBusca $confirmacaoBusca,
    ) {}

    /** @return Collection<int, Pessoa> */
    public function buscar(string $termo, int $limite = 20): Collection
    {
        $normalizado = NomeBusca::normalizar($termo);
        if ($normalizado === '') {
            return new Collection;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $normalizado).'%';

        return Pessoa::query()
            ->select(['id', 'nome_exibicao', 'nome_busca', 'ativo', 'revisao'])
            ->where(function ($q) use ($like): void {
                $q->whereRaw("nome_busca LIKE ? ESCAPE '\\'", [$like])
                    ->orWhere(function ($q2) use ($like): void {
                        $q2->whereNull('nome_busca')->whereRaw("lower(nome_exibicao) LIKE ? ESCAPE '\\'", [$like]);
                    });
            })
            ->orderBy('nome_exibicao')
            ->limit($limite)
            ->get();
    }

    public function temSemelhantes(string $nome): bool
    {
        return $this->buscar($nome, 1)->isNotEmpty();
    }

    /**
     * @param  array{nome_exibicao: string, telefone?: ?string, email?: ?string, estado?: ?string, pais?: ?string}  $dados
     */
    public function criar(array $dados, Usuario $ator, string $tokenBusca): Pessoa
    {
        $nome = trim((string) $dados['nome_exibicao']);
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 150) {
            throw new \InvalidArgumentException('Informe o nome de exibição (2 a 150 caracteres).');
        }
        if ($tokenBusca === '') {
            throw new SemelhancaNaoConfirmadaException('É obrigatório buscar antes de cadastrar e confirmar que nenhum semelhante corresponde à pessoa.');
        }
        $confirmacao = $this->confirmacaoBusca->resgatar($tokenBusca, $ator->getKey());
        $idsAtuais = $this->buscar($confirmacao['termo'], 50)->pluck('id')->map(fn ($id) => (int) $id)->sort()->implode(',');
        if ($idsAtuais !== $confirmacao['ids']) {
            throw new SemelhancaNaoConfirmadaException('A lista de semelhantes mudou desde a busca. Refaça a busca antes de cadastrar.');
        }

        return DB::transaction(function () use ($dados, $nome, $ator): Pessoa {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [InicializarMesa::LOCK_KEY]);
            }
            $pessoa = new Pessoa;
            $pessoa->nome_exibicao = $nome;
            $pessoa->telefone = $dados['telefone'] ?? null;
            $pessoa->email = $dados['email'] ?? null;
            $pessoa->estado = $this->limpar($dados['estado'] ?? null);
            $pessoa->pais = $this->limpar($dados['pais'] ?? null);
            $pessoa->ativo = true;
            $pessoa->revisao = 1;
            $pessoa->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => 'pessoa.criada',
                'entidade' => 'pessoas',
                'entidade_id' => (string) $pessoa->getKey(),
                'depois' => ['ativo' => true, 'revisao' => 1],
            ]);

            return $pessoa;
        });
    }

    /**
     * @param  array{nome_exibicao?: string, telefone?: ?string, email?: ?string, estado?: ?string, pais?: ?string, ativo?: bool}  $dados
     */
    public function editar(
        int $pessoaId,
        array $dados,
        int $revisaoEsperada,
        Usuario $ator,
        ?string $motivo = null,
        bool $confirmouPerda = false,
    ): Pessoa {
        return DB::transaction(function () use ($pessoaId, $dados, $revisaoEsperada, $ator, $motivo, $confirmouPerda): Pessoa {
            $ator = $this->exigirAutoridadeVigente($ator);
            $pessoa = Pessoa::query()->lockForUpdate()->find($pessoaId);
            if (! $pessoa instanceof Pessoa) {
                throw new \InvalidArgumentException('Pessoa inexistente.');
            }
            if ((int) $pessoa->revisao !== $revisaoEsperada) {
                throw new ConflitoRevisaoException('O cadastro foi alterado por outra operação. Recarregue antes de salvar.');
            }

            $novoAtivo = array_key_exists('ativo', $dados) ? (bool) $dados['ativo'] : (bool) $pessoa->ativo;
            $inativando = $pessoa->ativo && ! $novoAtivo;
            if ($inativando) {
                if (trim((string) $motivo) === '') {
                    throw new InativacaoSemMotivoException('Informe o motivo da inativação.');
                }
                if (! $confirmouPerda && $this->exigeConfirmacaoPerda($pessoa, $ator)) {
                    throw new ConfirmacaoPerdaNecessariaException('Esta inativação atinge a própria pessoa ou a última autoridade CG/SG vigente. Confirme a perda concreta de acesso.');
                }
            }

            $antes = ['ativo' => (bool) $pessoa->ativo, 'revisao' => (int) $pessoa->revisao];
            $nome = trim((string) ($dados['nome_exibicao'] ?? $pessoa->nome_exibicao));
            if (mb_strlen($nome) < 2 || mb_strlen($nome) > 150) {
                throw new \InvalidArgumentException('Informe o nome de exibição (2 a 150 caracteres).');
            }
            $pessoa->nome_exibicao = $nome;
            if (array_key_exists('telefone', $dados)) {
                $pessoa->telefone = $dados['telefone'];
            }
            if (array_key_exists('email', $dados)) {
                $pessoa->email = $dados['email'];
            }
            if (array_key_exists('estado', $dados)) {
                $pessoa->estado = $this->limpar($dados['estado']);
            }
            if (array_key_exists('pais', $dados)) {
                $pessoa->pais = $this->limpar($dados['pais']);
            }
            $pessoa->ativo = $novoAtivo;
            $pessoa->revisao = $revisaoEsperada + 1;
            $pessoa->save();

            if ($inativando) {
                $this->invalidacao->invalidarDaPessoa($pessoa->getKey());
            }

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'identidade',
                'acao' => $inativando ? 'pessoa.inativada' : 'pessoa.actualizada',
                'justificativa' => $inativando ? mb_substr(trim((string) $motivo), 0, 200) : null,
                'entidade' => 'pessoas',
                'entidade_id' => (string) $pessoa->getKey(),
                'antes' => $antes,
                'depois' => ['ativo' => (bool) $pessoa->ativo, 'revisao' => $pessoa->revisao],
            ]);

            return $pessoa->refresh();
        });
    }

    private function exigirAutoridadeVigente(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && ($this->capacidades->temEncargoVigente((int) $atual->pessoa_id, 'CG') || $this->capacidades->temEncargoVigente((int) $atual->pessoa_id, 'SG'));
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }

    private function limpar(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim($valor);

        return $texto === '' ? null : $texto;
    }

    private function exigeConfirmacaoPerda(Pessoa $pessoa, Usuario $ator): bool
    {
        if ($pessoa->getKey() === $ator->pessoa_id) {
            return true;
        }
        $agora = CarbonImmutable::now()->utc();
        $vigentes = fn () => DesignacaoServico::query()
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', ['CG', 'SG']));

        $esta = $vigentes()->where('pessoa_id', $pessoa->getKey())->exists();
        if (! $esta) {
            return false;
        }

        return ! $vigentes()->where('pessoa_id', '!=', $pessoa->getKey())->exists();
    }
}
