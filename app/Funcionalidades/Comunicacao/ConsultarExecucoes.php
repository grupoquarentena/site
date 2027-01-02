<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\ValidarIntegracao;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Configuracao;
use App\Models\ExecucaoRotina;
use App\Models\MensagemSaida;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** Diagnóstico operacional sanitizado e intervenção autorizada (Story 4.6). */
class ConsultarExecucoes
{
    public const STATUS = ['pendente', 'processando', 'aceito_tecnico', 'falha', 'desconhecido', 'suspenso'];

    public function __construct(
        private readonly ValidarIntegracao $integracoes,
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
    ) {}

    /** @return array<string, mixed> */
    public function visao(?string $status, int $pagina = 1, int $porPagina = 25): array
    {
        $erroFiltro = null;
        if ($status !== null && ! in_array($status, self::STATUS, true)) {
            $erroFiltro = 'Filtro de status inválido; nenhuma lista foi exibida.';
            $status = null;
        }
        $pagina = max(1, $pagina);
        $porPagina = max(1, min(50, $porPagina));
        $rotinas = [];
        foreach (RotinaProgramada::query()->orderBy('id')->limit(100)->get() as $rotina) {
            $ultima = ExecucaoRotina::query()->where('rotina_chave', $rotina->chave)->orderByDesc('id')->first();
            $heartbeat = null;
            $execEstado = 'nunca_executou';
            if ($ultima instanceof ExecucaoRotina) {
                $hb = $ultima->getAttribute('heartbeat_em');
                $heartbeat = $hb !== null ? (string) $hb : null;
                $execEstado = (string) $ultima->status;
                if ($execEstado === 'em_execucao') {
                    $hbDate = $this->comoUtc($hb);
                    if (! $hbDate instanceof CarbonImmutable || $hbDate->lt(CarbonImmutable::now()->utc()->subMinutes(5))) {
                        $execEstado = 'desconhecido_sem_heartbeat';
                    }
                }
            }
            $rotinas[] = [
                'chave' => (string) $rotina->chave,
                'nome' => (string) $rotina->nome,
                'ativo' => (bool) $rotina->ativo,
                'versao' => (int) $rotina->versao,
                'ultima_execucao' => $ultima instanceof ExecucaoRotina ? [
                    'id' => (int) $ultima->getKey(), 'status' => (string) $ultima->status, 'estado_efetivo' => $execEstado,
                    'iniciada_em' => (string) $ultima->getAttribute('iniciada_em'), 'terminada_em' => $ultima->getAttribute('terminada_em'),
                    'heartbeat_em' => $heartbeat, 'erro_redigido' => $ultima->erro_redigido,
                ] : null,
                'proxima_execucao' => $rotina->proxima_execucao !== null ? (string) $rotina->getAttribute('proxima_execucao') : null,
            ];
        }
        $integracoes = [];
        foreach ($this->integracoes->listar() as $item) {
            $integracoes[] = [
                'chave' => $item['chave'] ?? null, 'nome' => $item['nome'] ?? null, 'ativo' => (bool) ($item['ativo'] ?? false),
                'revisao' => (int) ($item['revisao'] ?? 0),
                'credencial_confirmada' => ! empty($item['credencial_confirmada']),
                'credencial_pendente' => ! empty($item['credencial_pendente']),
            ];
        }
        $contagens = [];
        foreach (self::STATUS as $s) {
            $contagens[$s] = 0;
        }
        foreach (MensagemSaida::query()->selectRaw('status, count(*) as total')->groupBy('status')->get() as $linha) {
            $s = (string) $linha->getAttribute('status');
            if (array_key_exists($s, $contagens)) {
                $contagens[$s] = (int) $linha->getAttribute('total');
            }
        }
        $schedulerRegistro = Configuracao::query()->where('chave', 'scheduler.heartbeat')->orderByDesc('versao')->first();
        $schedulerValor = $schedulerRegistro instanceof Configuracao ? $schedulerRegistro->getAttribute('valor_publicavel') : null;
        $schedulerEm = is_array($schedulerValor) && is_string($schedulerValor['em'] ?? null) ? $schedulerValor['em'] : null;
        $schedulerData = $this->comoUtc($schedulerEm);
        $schedulerEstado = $schedulerData instanceof CarbonImmutable && $schedulerData->gte(CarbonImmutable::now()->utc()->subMinutes(5))
            ? 'heartbeat_recente' : 'desconhecido_sem_heartbeat';
        $opcionais = [
            'redis' => $this->estadoOpcional('redis'),
            'minio' => $this->estadoOpcional('minio'),
        ];
        if ($erroFiltro !== null) {
            return [
                'rotinas' => $rotinas, 'integracoes' => $integracoes, 'contagens' => $contagens,
                'mensagens' => [], 'filtro_status' => null, 'pagina' => 1, 'paginas' => 1, 'total' => 0,
                'erro_filtro' => $erroFiltro, 'opcionais' => $opcionais,
                'scheduler' => ['heartbeat_em' => $schedulerEm, 'estado' => $schedulerEstado],
                'failed_jobs_expostos' => false,
            ];
        }
        $query = MensagemSaida::query()->select(['id', 'status', 'modelo_chave', 'modelo_versao', 'origem', 'tentativas', 'correlacao', 'erro_redigido', 'externo_id', 'atualizado_em', 'proxima_tentativa_em']);
        if ($status !== null) {
            $query->where('status', $status);
        }
        $total = (clone $query)->count();
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min($pagina, $paginas);
        $mensagens = $query->orderByDesc('id')->forPage($pagina, $porPagina)->get()->map(function (MensagemSaida $m): array {
            $atualizado = $m->getAttribute('atualizado_em');

            return [
                'id' => (int) $m->getKey(),
                'status' => (string) $m->status,
                'modelo_chave' => (string) $m->modelo_chave,
                'modelo_versao' => (int) $m->modelo_versao,
                'origem' => (string) $m->origem,
                'tentativas' => (int) $m->tentativas,
                'correlacao' => (string) $m->correlacao,
                'erro_redigido' => $m->erro_redigido,
                'externo_id' => $m->externo_id,
                'atualizado_em' => $atualizado !== null ? (string) $atualizado : null,
                'proxima_tentativa_em' => $m->proxima_tentativa_em !== null ? (string) $m->getAttribute('proxima_tentativa_em') : null,
            ];
        })->all();

        return [
            'rotinas' => $rotinas,
            'integracoes' => $integracoes,
            'contagens' => $contagens,
            'mensagens' => $mensagens,
            'filtro_status' => $status,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'total' => $total,
            'erro_filtro' => $erroFiltro,
            'opcionais' => $opcionais,
            'scheduler' => ['heartbeat_em' => $schedulerEm, 'estado' => $schedulerEstado],
            'failed_jobs_expostos' => false,
        ];
    }

    public function reprocessar(int $mensagemId, Usuario $ator): MensagemSaida
    {
        $mensagem = DB::transaction(function () use ($mensagemId, $ator): MensagemSaida {
            $ator = $this->exigirAutoridade($ator);
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagemId);
            if (! $atual instanceof MensagemSaida) {
                throw new \InvalidArgumentException('Mensagem inexistente.');
            }
            if ($atual->status === 'desconhecido') {
                throw new \InvalidArgumentException('Resultado desconhecido exige reconciliação de evidência antes de novo efeito.');
            }
            if ($atual->status !== 'falha') {
                throw new \InvalidArgumentException('Somente mensagens em falha definitiva podem ser reprocessadas.');
            }
            $atual->status = 'pendente';
            $atual->erro_redigido = null;
            $atual->proxima_tentativa_em = null;
            $atual->atualizado_em = CarbonImmutable::now()->utc();
            $atual->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) $atual->correlacao,
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'diagnostico.reprocessamento_solicitado',
                'entidade' => 'mensagens_saida', 'entidade_id' => (string) $atual->getKey(),
                'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => 'pendente', 'tentativas' => (int) $atual->tentativas, 'chave_reutilizada' => true],
            ]);

            return $atual->refresh();
        });
        $marca = (string) $mensagem->getAttribute('atualizado_em');
        try {
            Queue::push(new EnviarMensagemJob((int) $mensagem->getKey()));
        } catch (\Throwable $e) {
            DB::transaction(function () use ($mensagem, $ator, $marca): void {
                $atual = MensagemSaida::query()->lockForUpdate()->find($mensagem->getKey());
                if (! $atual instanceof MensagemSaida) {
                    return;
                }
                $aindaPendenteDestaSolicitacao = $atual->status === 'pendente' && (string) $atual->getAttribute('atualizado_em') === $marca;
                if ($aindaPendenteDestaSolicitacao) {
                    $atual->status = 'falha';
                    $atual->erro_redigido = 'Falha ao enfileirar reprocessamento; nenhum envio ocorreu.';
                    $atual->atualizado_em = CarbonImmutable::now()->utc();
                    $atual->save();
                }
                $this->auditoria->registrar([
                    'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) $atual->correlacao,
                    'origem' => 'web', 'modulo' => 'comunicacao',
                    'acao' => $aindaPendenteDestaSolicitacao ? 'diagnostico.reprocessamento_agendamento_falhou' : 'diagnostico.reprocessamento_agendamento_falhou_concorrente',
                    'entidade' => 'mensagens_saida', 'entidade_id' => (string) $atual->getKey(),
                    'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => (string) $atual->status, 'sobrescreveu' => $aindaPendenteDestaSolicitacao],
                ]);
            });
            throw new \RuntimeException('Falha ao enfileirar reprocessamento; estado preservado conforme solicitação vigente.', 0, $e);
        }

        return $mensagem;
    }

    public function reconciliar(int $mensagemId, string $resultado, string $evidenciaReferencia, Usuario $ator): MensagemSaida
    {
        if (! in_array($resultado, ['nao_enviado', 'aceito'], true)) {
            throw new \InvalidArgumentException('Resultado de reconciliação inválido.');
        }
        $evidencia = trim($evidenciaReferencia);
        if (preg_match('/^[A-Za-z0-9 ._:\/-]{3,200}$/', $evidencia) !== 1) {
            throw new \InvalidArgumentException('Referência de evidência inválida; use 3–200 caracteres sanitizados (sem conteúdo privado).');
        }

        return DB::transaction(function () use ($mensagemId, $resultado, $evidencia, $ator): MensagemSaida {
            $ator = $this->exigirAutoridade($ator);
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagemId);
            if (! $atual instanceof MensagemSaida) {
                throw new \InvalidArgumentException('Mensagem inexistente.');
            }
            if ($atual->status !== 'desconhecido') {
                throw new \InvalidArgumentException('Somente resultado desconhecido pode ser reconciliado.');
            }
            if ($resultado === 'nao_enviado') {
                $atual->status = 'falha';
                $atual->erro_redigido = 'Reconhecido como não enviado por operador autorizado; reprocessável com a mesma intenção.';
            } else {
                $atual->status = 'aceito_tecnico';
                $atual->erro_redigido = null;
            }
            $atual->proxima_tentativa_em = null;
            $atual->atualizado_em = CarbonImmutable::now()->utc();
            $atual->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) $atual->correlacao,
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'diagnostico.reconciliado',
                'entidade' => 'mensagens_saida', 'entidade_id' => (string) $atual->getKey(),
                'depois' => ['mensagem_id' => (int) $atual->getKey(), 'resultado' => $resultado, 'evidencia_referencia' => $evidencia, 'status' => (string) $atual->status],
            ]);

            return $atual->refresh();
        });
    }

    private function estadoOpcional(string $nome): string
    {
        $habilitado = (bool) config('comunicacao.opcionais.'.$nome.'_habilitado', false);
        if (! $habilitado) {
            return 'nao_habilitado_nao_instalado';
        }

        return 'habilitado_sem_verificacao_de_saude';
    }

    private function comoUtc(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }
        if (is_string($valor) && $valor !== '') {
            return CarbonImmutable::parse($valor)->utc();
        }

        return null;
    }

    private function exigirAutoridade(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_diagnostico', null, 'gestao_completa');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade de diagnóstico revogada no momento da operação.');
        }

        return $atual;
    }
}
