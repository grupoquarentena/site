<?php

namespace App\Funcionalidades\Servico;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\ConfirmacaoServico;
use App\Models\DesignacaoServico;
use App\Models\Pessoa;
use App\Models\RegraServico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConciliarMandatos
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly EncerrarMandato $encerrarMandato,
    ) {}

    /** @return Collection<int, RegraServico> */
    public function listarRegras(): Collection
    {
        return RegraServico::query()->orderBy('id')->get();
    }

    /** @return Collection<int, ConfirmacaoServico> */
    public function listarConfirmacoes(): Collection
    {
        return ConfirmacaoServico::query()
            ->with(['designacao.pessoa', 'designacao.encargo', 'regra', 'registrador'])
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }

    /** @return Collection<int, DesignacaoServico> */
    public function designacoesElegiveis(): Collection
    {
        return DesignacaoServico::query()
            ->with(['pessoa', 'encargo'])
            ->where('status', 'ativo')
            ->orderBy('id')
            ->limit(500)
            ->get();
    }

    public function criarConfirmacao(
        int $designacaoId,
        int $regraId,
        string $confirmadorRef,
        string $referencia,
        string $motivo,
        Usuario $ator,
    ): ConfirmacaoServico {
        $confirmadorRef = trim($confirmadorRef);
        $referencia = trim($referencia);
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da confirmação.');
        }
        if ($referencia === '') {
            throw new \InvalidArgumentException('Informe a referência verificável mínima restrita.');
        }
        if ($confirmadorRef === '') {
            throw new \InvalidArgumentException('Informe a autoridade confirmadora (D5).');
        }
        $permitidos = config('identidade.confirmadores_d5', []);
        if (! is_array($permitidos) || ! in_array($confirmadorRef, $permitidos, true)) {
            throw new \InvalidArgumentException('Autoridade confirmadora não homologada (D5); confirmação negada.');
        }

        return DB::transaction(function () use ($designacaoId, $regraId, $confirmadorRef, $referencia, $motivo, $ator): ConfirmacaoServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            if ($this->eAutoconfirmacao($ator, $confirmadorRef)) {
                throw new \InvalidArgumentException('Autoconfirmação negada: a autoridade confirmadora (D5) deve ser distinta do operador registrador.');
            }
            $regra = RegraServico::query()->lockForUpdate()->find($regraId);
            if (! $regra instanceof RegraServico || ! $regra->habilitada) {
                throw new \InvalidArgumentException('Regra institucional inexistente ou desabilitada; habilitação explícita é obrigatória.');
            }
            $designacao = DesignacaoServico::query()->lockForUpdate()->find($designacaoId);
            if (! $designacao instanceof DesignacaoServico || $designacao->status !== 'ativo') {
                throw new \InvalidArgumentException('Designação inexistente ou fora do estado ativo.');
            }
            $agora = CarbonImmutable::now()->utc();
            $termino = $this->comoUtc($designacao->termino);
            if ($termino === null || $agora >= $termino) {
                throw new \InvalidArgumentException('Designação já vencida; a manutenção deve concluir o mandato pelo término.');
            }
            $duplicada = ConfirmacaoServico::query()
                ->where('designacao_id', $designacao->getKey())
                ->where('regra_id', $regra->getKey())
                ->whereIn('estado', ['pendente', 'aplicada'])
                ->exists();
            if ($duplicada) {
                throw new \InvalidArgumentException('Já existe confirmação pendente ou aplicada para esta designação e regra.');
            }

            $confirmacao = new ConfirmacaoServico;
            $confirmacao->designacao_id = $designacao->getKey();
            $confirmacao->regra_id = $regra->getKey();
            $confirmacao->versao_regra = (int) $regra->revisao;
            $confirmacao->confirmador_ref = mb_substr($confirmadorRef, 0, 200);
            $confirmacao->registrado_por_usuario_id = $ator->getKey();
            $confirmacao->motivo = mb_substr($motivo, 0, 500);
            $confirmacao->referencia = mb_substr($referencia, 0, 200);
            $confirmacao->correlacao_id = (string) Str::uuid();
            $confirmacao->estado = 'pendente';
            $confirmacao->revisao = 1;
            $confirmacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) $confirmacao->correlacao_id,
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'confirmacao.registrada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'confirmacoes_servico',
                'entidade_id' => (string) $confirmacao->getKey(),
                'depois' => $this->redigir($confirmacao),
            ]);

            return $confirmacao->refresh();
        });
    }

    public function habilitarRegra(int $regraId, bool $habilitada, string $decisaoRef, bool $confirmouCiencia, Usuario $ator): RegraServico
    {
        $decisaoRef = trim($decisaoRef);
        if ($decisaoRef === '') {
            throw new \InvalidArgumentException('Informe a referência da decisão institucional que autoriza a mudança da regra.');
        }
        if (! $confirmouCiencia) {
            throw new \InvalidArgumentException('Confirme ciência das consequências da habilitação/desabilitação da regra.');
        }

        return DB::transaction(function () use ($regraId, $habilitada, $decisaoRef, $ator): RegraServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            $regra = RegraServico::query()->lockForUpdate()->find($regraId);
            if (! $regra instanceof RegraServico) {
                throw new \InvalidArgumentException('Regra inexistente.');
            }
            $antes = ['habilitada' => (bool) $regra->habilitada, 'revisao' => (int) $regra->revisao];
            $regra->habilitada = $habilitada;
            $regra->revisao = (int) $regra->revisao + 1;
            $regra->autor_id = $ator->getKey();
            $regra->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'regra.actualizada',
                'justificativa' => mb_substr($decisaoRef, 0, 200),
                'entidade' => 'regras_servico',
                'entidade_id' => (string) $regra->getKey(),
                'antes' => $antes,
                'depois' => ['chave' => $regra->chave, 'habilitada' => (bool) $regra->habilitada, 'revisao' => (int) $regra->revisao],
            ]);

            return $regra->refresh();
        });
    }

    public function cancelar(int $confirmacaoId, string $motivo, Usuario $ator): ConfirmacaoServico
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo do cancelamento.');
        }

        return DB::transaction(function () use ($confirmacaoId, $motivo, $ator): ConfirmacaoServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            $confirmacao = ConfirmacaoServico::query()->lockForUpdate()->find($confirmacaoId);
            if (! $confirmacao instanceof ConfirmacaoServico) {
                throw new \InvalidArgumentException('Confirmação inexistente.');
            }
            if ($confirmacao->estado !== 'pendente') {
                throw new \InvalidArgumentException('Somente confirmações pendentes podem ser canceladas.');
            }
            $antes = $this->redigir($confirmacao);
            $confirmacao->estado = 'cancelada';
            $confirmacao->revisao = (int) $confirmacao->revisao + 1;
            $confirmacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) $confirmacao->correlacao_id,
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'confirmacao.cancelada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'confirmacoes_servico',
                'entidade_id' => (string) $confirmacao->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($confirmacao),
            ]);

            return $confirmacao->refresh();
        });
    }

    /** Conclui mandatos ativos cujo término previsto já passou (idempotente; retoma atrasos sem duplicar). */
    public function concluirVencidos(string $origem = 'job', ?string $correlacao = null): int
    {
        $agora = CarbonImmutable::now()->utc();
        $ids = DesignacaoServico::query()
            ->where('status', 'ativo')
            ->where('termino', '<=', $agora)
            ->orderBy('id')
            ->pluck('id');
        $concluidas = 0;
        foreach ($ids as $id) {
            $resultado = $this->encerrarMandato->encerrarPorSistema(
                (int) $id,
                'concluido',
                'Término do período previsto (manutenção)',
                $origem,
                $correlacao,
            );
            if ($resultado instanceof DesignacaoServico) {
                $concluidas++;
            }
        }

        return $concluidas;
    }

    /**
     * Aplica uma confirmação pendente: revalida regra/versão/designação sob lock e transiciona uma única vez.
     * Cancelada/obsoleta não produz efeito; confirmação já aplicada retorna null sem duplicar.
     */
    public function processarConfirmacao(int $confirmacaoId, string $origem = 'job', ?string $correlacao = null): ?DesignacaoServico
    {
        return DB::transaction(function () use ($confirmacaoId, $origem, $correlacao): ?DesignacaoServico {
            $confirmacao = ConfirmacaoServico::query()->lockForUpdate()->find($confirmacaoId);
            if (! $confirmacao instanceof ConfirmacaoServico || $confirmacao->estado !== 'pendente') {
                return null;
            }
            $regra = RegraServico::query()->lockForUpdate()->find($confirmacao->regra_id);
            $designacao = DesignacaoServico::query()->lockForUpdate()->find($confirmacao->designacao_id);
            $agora = CarbonImmutable::now()->utc();
            $termino = $designacao instanceof DesignacaoServico ? $this->comoUtc($designacao->termino) : null;

            $obsoleta = ! $regra instanceof RegraServico
                || ! $regra->habilitada
                || (int) $regra->revisao !== (int) $confirmacao->versao_regra
                || ! $this->autoridadeConfirmadoraValida($confirmacao)
                || ! $designacao instanceof DesignacaoServico
                || $designacao->status !== 'ativo'
                || $termino === null
                || $agora >= $termino;

            if ($obsoleta) {
                $this->marcarObsoleta($confirmacao, $origem, $correlacao);

                return null;
            }

            $resultado = $this->encerrarMandato->encerrarPorSistema(
                (int) $designacao->getKey(),
                'destituido',
                (string) $confirmacao->motivo,
                $origem,
                $correlacao ?? (string) $confirmacao->correlacao_id,
                'job:conciliar-mandatos',
                (string) $confirmacao->referencia,
            );
            if (! $resultado instanceof DesignacaoServico) {
                $this->marcarObsoleta($confirmacao, $origem, $correlacao);

                return null;
            }

            $confirmacao->estado = 'aplicada';
            $confirmacao->processado_em = $agora;
            $confirmacao->revisao = (int) $confirmacao->revisao + 1;
            $confirmacao->save();

            $this->auditoria->registrar([
                'ator_tipo' => 'job',
                'ator_referencia' => 'job:conciliar-mandatos',
                'correlacao_id' => $correlacao ?? (string) $confirmacao->correlacao_id,
                'origem' => $origem,
                'modulo' => 'servico',
                'acao' => 'confirmacao.aplicada',
                'justificativa' => mb_substr((string) $confirmacao->motivo, 0, 200),
                'entidade' => 'confirmacoes_servico',
                'entidade_id' => (string) $confirmacao->getKey(),
                'depois' => $this->redigir($confirmacao),
            ]);

            return $resultado;
        });
    }

    public function processarPendentes(string $origem = 'job'): int
    {
        $ids = ConfirmacaoServico::query()->where('estado', 'pendente')->orderBy('id')->pluck('id');
        $processadas = 0;
        foreach ($ids as $id) {
            $resultado = $this->processarConfirmacao((int) $id, $origem);
            if ($resultado instanceof DesignacaoServico) {
                $processadas++;
            }
        }

        return $processadas;
    }

    /** @return array{concluidas: int, pendentes: int} */
    public function executarManutencao(): array
    {
        return [
            'concluidas' => $this->concluirVencidos('manutencao'),
            'pendentes' => $this->processarPendentes('manutencao'),
        ];
    }

    private function marcarObsoleta(ConfirmacaoServico $confirmacao, string $origem, ?string $correlacao): void
    {
        $confirmacao->estado = 'cancelada';
        $confirmacao->processado_em = CarbonImmutable::now()->utc();
        $confirmacao->revisao = (int) $confirmacao->revisao + 1;
        $confirmacao->save();

        $this->auditoria->registrar([
            'ator_tipo' => 'job',
            'ator_referencia' => 'job:conciliar-mandatos',
            'correlacao_id' => $correlacao ?? (string) $confirmacao->correlacao_id,
            'origem' => $origem,
            'modulo' => 'servico',
            'acao' => 'confirmacao.obsoleta',
            'entidade' => 'confirmacoes_servico',
            'entidade_id' => (string) $confirmacao->getKey(),
            'depois' => $this->redigir($confirmacao),
        ]);
    }

    /** @return array<string, mixed> */
    private function redigir(ConfirmacaoServico $confirmacao): array
    {
        return [
            'designacao_id' => $confirmacao->designacao_id,
            'regra_id' => $confirmacao->regra_id,
            'versao_regra' => (int) $confirmacao->versao_regra,
            'confirmador_ref' => $confirmacao->confirmador_ref,
            'registrado_por_usuario_id' => $confirmacao->registrado_por_usuario_id,
            'motivo' => $confirmacao->motivo,
            'referencia' => '[restrita]',
            'estado' => $confirmacao->estado,
            'revisao' => (int) $confirmacao->revisao,
            'processado_em' => $this->comoUtc($confirmacao->processado_em)?->toIso8601String(),
        ];
    }

    /** Revalida na aplicação: autoridade ainda homologada (D5) e distinta do registrador. */
    private function autoridadeConfirmadoraValida(ConfirmacaoServico $confirmacao): bool
    {
        $permitidos = config('identidade.confirmadores_d5', []);
        if (! is_array($permitidos) || ! in_array((string) $confirmacao->confirmador_ref, $permitidos, true)) {
            return false;
        }
        $registrador = Usuario::query()->with('pessoa')->find($confirmacao->registrado_por_usuario_id);
        if (! $registrador instanceof Usuario) {
            return false;
        }

        return ! $this->eAutoconfirmacao($registrador, (string) $confirmacao->confirmador_ref);
    }

    private function eAutoconfirmacao(Usuario $ator, string $confirmadorRef): bool
    {
        $pessoa = $ator->pessoa;
        $nome = $pessoa instanceof Pessoa ? trim((string) $pessoa->nome_exibicao) : '';

        return $confirmadorRef === (string) $ator->getKey()
            || $confirmadorRef === (string) $ator->pessoa_id
            || ($nome !== '' && mb_strtolower($confirmadorRef) === mb_strtolower($nome));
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
