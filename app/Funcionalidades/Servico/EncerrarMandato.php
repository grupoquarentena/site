<?php

namespace App\Funcionalidades\Servico;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Models\DesignacaoServico;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EncerrarMandato
{
    public const ESTADOS_FINAIS = ['concluido', 'entregue', 'destituido'];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    public function encerrar(
        int $designacaoId,
        string $estadoFinal,
        string $motivo,
        ?string $fundamentoRef,
        bool $confirmouCiencia,
        int $revisaoEsperada,
        Usuario $ator,
    ): DesignacaoServico {
        if (! in_array($estadoFinal, self::ESTADOS_FINAIS, true)) {
            throw new \InvalidArgumentException('Estado final inválido (use concluido, entregue ou destituido).');
        }
        if (trim($motivo) === '') {
            throw new \InvalidArgumentException('Informe o motivo do encerramento.');
        }
        if (! $confirmouCiencia) {
            throw new \InvalidArgumentException('Confirme ciência das consequências do encerramento (revogação imediata das capacidades do mandato).');
        }
        if ($estadoFinal === 'destituido') {
            if (! config('identidade.destituicao_habilitada', false)) {
                throw new EncerramentoIndisponivelException('Destituição manual indisponível até a decisão institucional D5 (autoridade confirmadora, prova mínima e guarda do fundamento).');
            }
            if (trim((string) $fundamentoRef) === '') {
                throw new \InvalidArgumentException('Informe o fundamento/referência institucional restrita da destituição.');
            }
        }

        return DB::transaction(function () use ($designacaoId, $estadoFinal, $motivo, $fundamentoRef, $revisaoEsperada, $ator): DesignacaoServico {
            $ator = $this->exigirAutoridadeVigente($ator);
            $designacao = DesignacaoServico::query()->lockForUpdate()->find($designacaoId);
            if (! $designacao instanceof DesignacaoServico) {
                throw new \InvalidArgumentException('Designação inexistente.');
            }

            $motivoNormalizado = mb_substr(trim($motivo), 0, 500);
            $fundamentoNormalizado = $estadoFinal === 'destituido' ? mb_substr(trim((string) $fundamentoRef), 0, 200) : null;
            if ((int) $designacao->revisao !== $revisaoEsperada) {
                // Repetição idempotente apenas quando o pedido é idêntico ao já efetivado (mesmo estado, motivo e fundamento).
                $repeticaoIdentica = $designacao->status === $estadoFinal
                    && $designacao->encerrada_em !== null
                    && $designacao->motivo_termino === $motivoNormalizado
                    && ($designacao->fundamento_ref ?? null) === $fundamentoNormalizado;
                if ($repeticaoIdentica) {
                    return $designacao;
                }
                throw new ConflitoRevisaoException('A designação foi alterada por outra operação. Recarregue antes de encerrar.');
            }
            if ($designacao->status !== 'ativo') {
                throw new \InvalidArgumentException('Designação já encerrada; recarregue antes de tentar novamente.');
            }

            $agora = CarbonImmutable::now()->utc();
            $terminoPrevisto = $this->comoUtc($designacao->termino);
            if ($estadoFinal === 'concluido' && ($terminoPrevisto === null || $agora < $terminoPrevisto)) {
                throw new \InvalidArgumentException('Conclusão somente é permitida após o fim do período previsto (D2).');
            }
            // Conclusão temporal: fim efetivo é a fronteira prevista; entrega/destituição revogam imediatamente.
            $efetivo = $estadoFinal === 'concluido' ? $terminoPrevisto : $agora;

            $antes = $this->redigir($designacao);
            $designacao->status = $estadoFinal;
            $designacao->encerrada_em = $efetivo;
            $designacao->efetivo_em = $efetivo;
            $designacao->registrado_em = $agora;
            $designacao->terminado_por_usuario_id = $ator->getKey();
            $designacao->motivo_termino = mb_substr(trim($motivo), 0, 500);
            $designacao->fundamento_ref = $estadoFinal === 'destituido' ? mb_substr(trim((string) $fundamentoRef), 0, 200) : null;
            $designacao->revisao = $revisaoEsperada + 1;
            $designacao->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'servico',
                'acao' => 'mandato.encerrado',
                'justificativa' => mb_substr(trim($motivo), 0, 200),
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($designacao),
            ]);

            return $designacao->refresh();
        });
    }

    /**
     * Transição aplicada por manutenção/job: sem usuário humano executor (ator técnico `job`),
     * mantendo separados operador/confirmador registrados e executor.
     */
    public function encerrarPorSistema(
        int $designacaoId,
        string $estadoFinal,
        string $motivo,
        string $origem = 'job',
        ?string $correlacao = null,
        ?string $atorReferencia = null,
        ?string $fundamentoRef = null,
    ): ?DesignacaoServico {
        if (! in_array($estadoFinal, ['concluido', 'destituido'], true)) {
            throw new \InvalidArgumentException('Estado final de sistema inválido.');
        }

        return DB::transaction(function () use ($designacaoId, $estadoFinal, $motivo, $origem, $correlacao, $atorReferencia, $fundamentoRef): ?DesignacaoServico {
            $designacao = DesignacaoServico::query()->lockForUpdate()->find($designacaoId);
            if (! $designacao instanceof DesignacaoServico || $designacao->status !== 'ativo') {
                return null;
            }
            $agora = CarbonImmutable::now()->utc();
            $terminoPrevisto = $this->comoUtc($designacao->termino);
            if ($estadoFinal === 'concluido' && ($terminoPrevisto === null || $agora < $terminoPrevisto)) {
                return null;
            }
            $efetivo = $estadoFinal === 'concluido' ? $terminoPrevisto : $agora;

            $antes = $this->redigir($designacao);
            $designacao->status = $estadoFinal;
            $designacao->encerrada_em = $efetivo;
            $designacao->efetivo_em = $efetivo;
            $designacao->registrado_em = $agora;
            $designacao->terminado_por_usuario_id = null;
            $designacao->motivo_termino = mb_substr(trim($motivo), 0, 500);
            $designacao->fundamento_ref = $estadoFinal === 'destituido' && $fundamentoRef !== null && trim($fundamentoRef) !== ''
                ? mb_substr(trim($fundamentoRef), 0, 200)
                : null;
            $designacao->revisao = (int) $designacao->revisao + 1;
            $designacao->save();

            $this->auditoria->registrar([
                'ator_tipo' => 'job',
                'ator_referencia' => $atorReferencia ?? 'job:conciliar-mandatos',
                'correlacao_id' => $correlacao ?? (string) Str::uuid(),
                'origem' => $origem,
                'modulo' => 'servico',
                'acao' => 'mandato.encerrado',
                'justificativa' => mb_substr(trim($motivo), 0, 200),
                'entidade' => 'designacoes_servico',
                'entidade_id' => (string) $designacao->getKey(),
                'antes' => $antes,
                'depois' => $this->redigir($designacao),
            ]);

            return $designacao->refresh();
        });
    }

    /** @return array<string, mixed> */
    private function redigir(DesignacaoServico $designacao): array
    {
        return [
            'pessoa_id' => $designacao->pessoa_id,
            'encargo_id' => $designacao->encargo_id,
            'status' => $designacao->status,
            'termino_previsto' => $this->comoUtc($designacao->termino)?->toIso8601String(),
            'efetivo_em' => $this->comoUtc($designacao->efetivo_em)?->toIso8601String(),
            'registrado_em' => $this->comoUtc($designacao->registrado_em)?->toIso8601String(),
            'terminado_por_usuario_id' => $designacao->terminado_por_usuario_id,
            'motivo_termino' => $designacao->motivo_termino,
            'fundamento_ref' => $designacao->fundamento_ref,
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
