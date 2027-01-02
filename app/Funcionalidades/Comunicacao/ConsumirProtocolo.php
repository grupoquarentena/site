<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Mail\AvisoProtocoloMail;
use App\Models\DesignacaoServico;
use App\Models\EventoOutbox;
use App\Models\GrupoMensagem;
use App\Models\MensagemSaida;
use App\Models\SolicitacaoAtendimento;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** Consumidor restrito do evento 2.5: obrigações privadas CG/SG + aviso sanitizado na Mesa (Story 4.8). */
class ConsumirProtocolo
{
    public const PAPEIS = ['CG', 'SG'];

    public const MODELO_CHAVE = 'aviso_protocolo_v1';

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly EnviarEmail $emails,
        private readonly VersionarModelo $versionar,
    ) {}

    /** @return array{eventos: int, obrigacoes_atendidas: int, mensagens_grupo_criadas: int} */
    public function executar(string $atorRef = 'command'): array
    {
        $eventos = $criadas = $atendidas = 0;
        $jobs = [];
        DB::transaction(function () use (&$eventos, &$criadas, &$atendidas, &$jobs): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:avisos-protocolo']);
            }
            $gate = (bool) config('comunicacao.avisos_protocolo.habilitado', false);
            $lista = EventoOutbox::query()->where('tipo', ReceberSolicitacao::TIPO_EVENTO)->orderBy('id')->limit(200)->get();
            foreach ($lista as $evento) {
                $eventos++;
                $evento = EventoOutbox::query()->lockForUpdate()->find($evento->getKey());
                if (! $evento instanceof EventoOutbox) {
                    continue;
                }
                $solicitacao = SolicitacaoAtendimento::query()->select(['id', 'protocolo', 'categoria'])->find($evento->solicitacao_id);
                if (! $solicitacao instanceof SolicitacaoAtendimento) {
                    continue;
                }
                $protocolo = (string) $solicitacao->protocolo;
                $categoria = (string) $solicitacao->categoria;
                $intencoes = is_array($evento->getAttribute('intencoes')) ? $evento->getAttribute('intencoes') : [];
                foreach (self::PAPEIS as $papel) {
                    $intencao = null;
                    foreach ($intencoes as $i) {
                        if (is_array($i) && ($i['papel'] ?? null) === $papel) {
                            $intencao = $i;
                            break;
                        }
                    }
                    if (! is_array($intencao)) {
                        continue;
                    }
                    $estado = $this->obterEstado($evento, $papel) ?? [
                        'evento_id' => (int) $evento->getKey(), 'papel' => $papel, 'protocolo' => $protocolo, 'categoria' => $categoria,
                        'estado' => 'pendente', 'motivo' => 'iniciado', 'mensagens' => [], 'tentativas' => 0,
                    ];
                    if (in_array($estado['estado'] ?? 'pendente', ['atendida', 'desconhecido'], true)) {
                        continue;
                    }
                    if (! $gate) {
                        $estado['motivo'] = 'gate_operacional_desligado';
                        $this->salvarEstado($evento, $papel, $estado);
                        $this->auditar('protocolo.obrigacao_pendente', $evento, ['papel' => $papel, 'motivo' => 'gate_operacional_desligado', 'protocolo' => $protocolo]);

                        continue;
                    }
                    $contas = $this->contasElegiveis($papel);
                    if ($contas === []) {
                        $motivo = $this->temTitularVigente($papel) ? 'sem_canal_homologado' : 'sem_titular_elegivel';
                        $estado['motivo'] = $motivo;
                        $this->salvarEstado($evento, $papel, $estado);
                        $this->auditar('protocolo.obrigacao_pendente', $evento, ['papel' => $papel, 'motivo' => $motivo, 'protocolo' => $protocolo]);

                        continue;
                    }
                    $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
                    $incerto = false;
                    foreach ($contas as $conta) {
                        $destinoHash = hash('sha256', strtolower((string) $conta->getAttribute('email')));
                        $chaveFisica = 'protocolo:'.$evento->getKey().':'.$papel.':email:'.$destinoHash;
                        $anterior = is_array($mensagens[$chaveFisica] ?? null) ? $mensagens[$chaveFisica] : null;
                        if ($anterior !== null && in_array($anterior['resultado'], ['aceito_tecnico', 'desconhecido'], true)) {
                            if ($anterior['resultado'] === 'desconhecido') {
                                $estado['estado'] = 'desconhecido';
                                $estado['motivo'] = 'resultado_incerto_requer_reconciliacao';
                                $incerto = true;
                                break;
                            }

                            continue;
                        }
                        $estado['tentativas'] = (int) ($estado['tentativas'] ?? 0) + 1;
                        try {
                            $this->emails->enviar((string) $conta->getAttribute('email'), new AvisoProtocoloMail($protocolo, $categoria));
                            $mensagens[$chaveFisica] = ['resultado' => 'aceito_tecnico', 'destino_hash' => $destinoHash];
                            $this->auditar('protocolo.aviso_email_aceito', $evento, ['papel' => $papel, 'destino_hash' => $destinoHash, 'protocolo' => $protocolo, 'resultado' => 'aceito_tecnico']);
                        } catch (\Throwable) {
                            $mensagens[$chaveFisica] = ['resultado' => 'desconhecido', 'destino_hash' => $destinoHash];
                            $estado['estado'] = 'desconhecido';
                            $estado['motivo'] = 'resultado_incerto_requer_reconciliacao';
                            $incerto = true;
                            $this->auditar('protocolo.aviso_email_desconhecido', $evento, ['papel' => $papel, 'destino_hash' => $destinoHash, 'protocolo' => $protocolo, 'resultado' => 'desconhecido']);
                            break;
                        }
                    }
                    $estado['mensagens'] = $mensagens;
                    if (! $incerto) {
                        $estado['estado'] = 'atendida';
                        $estado['motivo'] = 'aceite_tecnico_transporte';
                        $estado['evidencia'] = 'aceite_smtp_por_papel';
                        $atendidas++;
                        $this->auditar('protocolo.obrigacao_atendida', $evento, ['papel' => $papel, 'protocolo' => $protocolo, 'evidencia' => 'aceite_smtp_por_papel']);
                    }
                    $this->salvarEstado($evento, $papel, $estado);
                }
                $job = $this->agendarAvisoGrupo($evento, $protocolo, $categoria, $gate);
                if ($job !== null) {
                    $criadas++;
                    $jobs[] = $job;
                }
            }
        });
        foreach ($jobs as $jobId) {
            Queue::push(new EnviarMensagemJob((int) $jobId));
        }

        return ['eventos' => $eventos, 'obrigacoes_atendidas' => $atendidas, 'mensagens_grupo_criadas' => $criadas];
    }

    /** @return array<string, mixed> */
    public function estadoSanitizado(): array
    {
        $obrigacoes = [];
        $grupos = [];
        $gate = (bool) config('comunicacao.avisos_protocolo.habilitado', false);
        $eventos = EventoOutbox::query()->where('tipo', ReceberSolicitacao::TIPO_EVENTO)->orderByDesc('id')->limit(200)->get();
        foreach ($eventos as $evento) {
            $s = SolicitacaoAtendimento::query()->select(['id', 'protocolo', 'categoria'])->find($evento->solicitacao_id);
            $protocolo = $s instanceof SolicitacaoAtendimento ? (string) $s->protocolo : '';
            $categoria = $s instanceof SolicitacaoAtendimento ? (string) $s->categoria : '';
            foreach (self::PAPEIS as $papel) {
                $estado = $this->obterEstado($evento, $papel);
                if ($estado !== null) {
                    $obrigacoes[] = [
                        'evento_id' => (int) $evento->getKey(), 'papel' => $papel, 'protocolo' => (string) ($estado['protocolo'] ?? $protocolo),
                        'categoria' => (string) ($estado['categoria'] ?? $categoria), 'estado' => (string) ($estado['estado'] ?? 'pendente'),
                        'motivo' => (string) ($estado['motivo'] ?? ''), 'tentativas' => (int) ($estado['tentativas'] ?? 0),
                        'evidencia' => (string) ($estado['evidencia'] ?? ''),
                    ];
                }
            }
            $msg = MensagemSaida::query()->where('chave_idempotencia', 'like', 'protocolo:'.$evento->getKey().':grupo:%')->first();
            if ($msg instanceof MensagemSaida) {
                $grupos[] = ['evento_id' => (int) $evento->getKey(), 'protocolo' => $protocolo, 'estado' => 'mensagem_criada', 'motivo' => 'aguardando_worker', 'mensagem_id' => (int) $msg->getKey()];
            } else {
                $motivo = 'pendente';
                if (! $gate) {
                    $motivo = 'gate_operacional_desligado';
                } elseif (! GrupoMensagem::query()->where('ativo', true)->where('finalidade', 'mesa')->exists()) {
                    $motivo = 'destino_mesa_pendente';
                } else {
                    try {
                        $modelo = $this->versionar->conteudoParaNovoEnvio(self::MODELO_CHAVE);
                        if ($modelo['modelo_id'] === null) {
                            $motivo = 'modelo_pendente';
                        }
                    } catch (MensagemIndisponivelException) {
                        $motivo = 'modelo_pendente';
                    }
                }
                $grupos[] = ['evento_id' => (int) $evento->getKey(), 'protocolo' => $protocolo, 'estado' => 'pendente', 'motivo' => $motivo, 'mensagem_id' => null];
            }
        }

        return ['gate' => $gate, 'obrigacoes' => $obrigacoes, 'grupos' => $grupos];
    }

    private function agendarAvisoGrupo(EventoOutbox $evento, string $protocolo, string $categoria, bool $gate): ?int
    {
        if (! $gate) {
            return null;
        }
        $prefixo = 'protocolo:'.$evento->getKey().':grupo:';
        $existente = MensagemSaida::query()->where('chave_idempotencia', 'like', $prefixo.'%')->first();
        if ($existente instanceof MensagemSaida) {
            return null;
        }
        $grupo = GrupoMensagem::query()->where('ativo', true)->where('finalidade', 'mesa')->orderBy('id')->first();
        if (! $grupo instanceof GrupoMensagem) {
            $this->auditar('protocolo.aviso_grupo_pendente', $evento, ['protocolo' => $protocolo, 'motivo' => 'destino_mesa_pendente']);

            return null;
        }
        try {
            $modelo = $this->versionar->conteudoParaNovoEnvio(self::MODELO_CHAVE);
        } catch (MensagemIndisponivelException) {
            return null;
        }
        if ($modelo['modelo_id'] === null) {
            return null;
        }
        $chave = $prefixo.$grupo->getKey();
        $agora = CarbonImmutable::now()->utc();
        $msg = new MensagemSaida;
        $msg->grupo_id = $grupo->getKey();
        $msg->modelo_id = $modelo['modelo_id'];
        $msg->modelo_chave = self::MODELO_CHAVE;
        $msg->modelo_versao = $modelo['versao'];
        $msg->dono_modulo = 'comunicacao';
        $msg->origem = 'protocolo';
        $msg->correlacao = (string) $evento->correlacao;
        $msg->status = 'pendente';
        $msg->chave_idempotencia = $chave;
        $msg->tentativas = 0;
        $msg->agendada_em = $agora;
        $msg->atualizado_em = $agora;
        $msg->evento_id = $evento->getKey();
        $msg->setAttribute('contexto_cifrado', ['evento_id' => (int) $evento->getKey(), 'protocolo' => $protocolo, 'categoria' => $categoria]);
        $msg->save();
        $this->auditar('protocolo.aviso_grupo_programado', $evento, ['protocolo' => $protocolo, 'mensagem_id' => (int) $msg->getKey(), 'destino' => 'grupo_mesa']);

        return (int) $msg->getKey();
    }

    /** @return list<Usuario> */
    private function contasElegiveis(string $papel): array
    {
        $agora = CarbonImmutable::now()->utc();
        $pessoas = DesignacaoServico::query()
            ->where('status', 'ativo')->where('inicio', '<=', $agora)->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $papel)->where('ativo', true))
            ->pluck('pessoa_id')->unique()->all();

        return Usuario::query()->where('ativo', true)->whereIn('pessoa_id', $pessoas)
            ->whereNotNull('email')->where('email', '!=', '')->orderBy('id')->get()->all();
    }

    private function temTitularVigente(string $papel): bool
    {
        $agora = CarbonImmutable::now()->utc();

        return DesignacaoServico::query()
            ->where('status', 'ativo')->where('inicio', '<=', $agora)->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $papel)->where('ativo', true))->exists();
    }

    /** @return array<string, mixed>|null */
    private function obterEstado(EventoOutbox $evento, string $papel): ?array
    {
        $intencoes = $evento->getAttribute('intencoes');
        if (! is_array($intencoes)) {
            return null;
        }
        foreach ($intencoes as $intencao) {
            if (is_array($intencao) && ($intencao['papel'] ?? null) === $papel && is_array($intencao['protocolo_estado'] ?? null)) {
                return $intencao['protocolo_estado'];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $estado */
    private function salvarEstado(EventoOutbox $evento, string $papel, array $estado): void
    {
        $intencoes = $evento->getAttribute('intencoes');
        if (! is_array($intencoes)) {
            return;
        }
        foreach ($intencoes as $indice => $intencao) {
            if (is_array($intencao) && ($intencao['papel'] ?? null) === $papel) {
                $intencoes[$indice]['protocolo_estado'] = $estado;
                break;
            }
        }
        $evento->setAttribute('intencoes', $intencoes);
        $evento->save();
    }

    /** @param array<string, mixed> $dados */
    private function auditar(string $acao, EventoOutbox $evento, array $dados): void
    {
        $this->auditoria->registrar([
            'ator_tipo' => 'sistema', 'ator_referencia' => 'consumidor:protocolo', 'correlacao_id' => (string) $evento->correlacao,
            'origem' => 'job', 'modulo' => 'comunicacao', 'acao' => $acao, 'entidade' => 'eventos_outbox', 'entidade_id' => (string) $evento->getKey(),
            'depois' => $dados,
        ]);
    }
}
