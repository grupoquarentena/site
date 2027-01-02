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
use Illuminate\Support\Str;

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
        $eventos = $criadas = 0;
        $atendidas = 0;
        $jobs = [];
        $envios = [];
        DB::transaction(function () use (&$eventos, &$criadas, &$atendidas, &$jobs, &$envios): void {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:avisos-protocolo']);
            }
            $gate = (bool) config('comunicacao.avisos_protocolo.habilitado', false);
            $lista = EventoOutbox::query()->where('tipo', ReceberSolicitacao::TIPO_EVENTO)->orderBy('id')->get();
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
                if ($intencoes === []) {
                    continue;
                }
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
                    $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
                    $emAndamento = ($estado['estado'] ?? '') === 'enviando';
                    foreach ($mensagens as $m) {
                        if (is_array($m) && ($m['resultado'] ?? null) === 'enviando') {
                            $emAndamento = true;
                        }
                    }
                    if (in_array($estado['estado'] ?? 'pendente', ['atendida', 'desconhecido'], true)) {
                        continue;
                    }
                    if ($emAndamento) {
                        $expira = $this->comoUtc($estado['reserva_expira_em'] ?? null);
                        if ($expira instanceof CarbonImmutable && $expira->gt(CarbonImmutable::now()->utc())) {
                            continue;
                        }
                        $this->marcarTodasIncerto($mensagens);
                        $estado['mensagens'] = $mensagens;
                        $estado['estado'] = 'desconhecido';
                        $estado['motivo'] = 'resultado_interrompido_sem_confirmacao';
                        unset($estado['reserva_id'], $estado['reserva_expira_em']);
                        $this->salvarEstado($evento, $papel, $estado);
                        $this->auditar('protocolo.aviso_email_desconhecido', $evento, ['papel' => $papel, 'protocolo' => $protocolo, 'resultado' => 'desconhecido', 'motivo' => 'interrupcao_sem_confirmacao']);

                        continue;
                    }
                    $anteriorIncerto = false;
                    foreach ($mensagens as $m) {
                        if (is_array($m) && ($m['resultado'] ?? null) === 'desconhecido') {
                            $anteriorIncerto = true;
                        }
                    }
                    if ($anteriorIncerto) {
                        $estado['estado'] = 'desconhecido';
                        $estado['motivo'] = 'resultado_incerto_requer_reconciliacao';
                        $this->salvarEstado($evento, $papel, $estado);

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
                    $pendentes = [];
                    foreach ($contas as $conta) {
                        $destinoHash = hash('sha256', strtolower((string) $conta->getAttribute('email')));
                        $chaveFisica = 'protocolo:'.$evento->getKey().':'.$papel.':email:'.$destinoHash;
                        if (is_array($mensagens[$chaveFisica] ?? null) && ($mensagens[$chaveFisica]['resultado'] ?? null) === 'aceito_tecnico') {
                            continue;
                        }
                        $pendentes[] = ['conta' => $conta, 'destino_hash' => $destinoHash, 'chave' => $chaveFisica];
                    }
                    if ($pendentes === []) {
                        $estado['estado'] = 'atendida';
                        $estado['motivo'] = 'aceite_tecnico_transporte';
                        $estado['evidencia'] = 'aceite_smtp_por_papel';
                        $atendidas++;
                        $this->salvarEstado($evento, $papel, $estado);
                        $this->auditar('protocolo.obrigacao_atendida', $evento, ['papel' => $papel, 'protocolo' => $protocolo, 'evidencia' => 'aceite_smtp_por_papel']);

                        continue;
                    }
                    $reservaId = (string) Str::uuid();
                    $ttl = max(30, (int) config('comunicacao.avisos_protocolo.reserva_ttl_segundos', 300));
                    $estado['estado'] = 'enviando';
                    $estado['motivo'] = 'aguardando_resultado_smtp';
                    $estado['reserva_id'] = $reservaId;
                    $estado['reserva_expira_em'] = CarbonImmutable::now()->utc()->addSeconds($ttl)->toIso8601String();
                    $estado['tentativas'] = (int) ($estado['tentativas'] ?? 0) + count($pendentes);
                    foreach ($pendentes as $pendente) {
                        $mensagens[$pendente['chave']] = ['resultado' => 'enviando', 'destino_hash' => $pendente['destino_hash']];
                        $envios[] = [
                            'evento_id' => (int) $evento->getKey(), 'papel' => $papel, 'email' => (string) $pendente['conta']->getAttribute('email'),
                            'conta_id' => (int) $pendente['conta']->getKey(),
                            'chave' => $pendente['chave'], 'destino_hash' => $pendente['destino_hash'], 'protocolo' => $protocolo, 'categoria' => $categoria,
                            'reserva_id' => $reservaId,
                        ];
                    }
                    $estado['mensagens'] = $mensagens;
                    $this->salvarEstado($evento, $papel, $estado);
                    $this->auditar('protocolo.aviso_email_reservado', $evento, ['papel' => $papel, 'protocolo' => $protocolo, 'reservas' => count($pendentes)]);
                }
                $job = $this->agendarAvisoGrupo($evento, $protocolo, $categoria, $gate);
                if ($job !== null) {
                    $criadas++;
                    $jobs[] = $job;
                }
            }
        });
        foreach ($envios as $envio) {
            if (! $this->obrigacaoEmEnviando($envio['evento_id'], $envio['papel'], (string) $envio['reserva_id'])) {
                continue;
            }
            if (! (bool) config('comunicacao.avisos_protocolo.habilitado', false)) {
                $this->cancelarReserva($envio, 'gate_operacional_desligado');

                continue;
            }
            if (! $this->contaAindaElegivel((int) $envio['conta_id'], (string) $envio['papel'], (string) $envio['email'])) {
                $this->cancelarReserva($envio, 'destinatario_alterado_antes_do_envio');

                continue;
            }
            try {
                $this->emails->enviar((string) $envio['email'], new AvisoProtocoloMail((string) $envio['protocolo'], (string) $envio['categoria']));
                if ($this->registrarAceite($envio)) {
                    $atendidas++;
                }
            } catch (\Throwable) {
                $this->registrarDesconhecido($envio);
            }
        }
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
                $grupos[] = ['evento_id' => (int) $evento->getKey(), 'protocolo' => $protocolo, 'estado' => 'mensagem_criada', 'motivo' => $msg->erro_redigido ?? 'worker', 'mensagem_id' => (int) $msg->getKey(), 'status_mensagem' => (string) $msg->status];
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
                $grupos[] = ['evento_id' => (int) $evento->getKey(), 'protocolo' => $protocolo, 'estado' => 'pendente', 'motivo' => $motivo, 'mensagem_id' => null, 'status_mensagem' => null];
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
        $msg->origem = 'evento';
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

    private function obrigacaoEmEnviando(int $eventoId, string $papel, string $reservaId): bool
    {
        $evento = EventoOutbox::query()->find($eventoId);
        $estado = $evento instanceof EventoOutbox ? $this->obterEstado($evento, $papel) : null;
        if (! is_array($estado) || ($estado['estado'] ?? '') !== 'enviando' || ! hash_equals((string) ($estado['reserva_id'] ?? ''), $reservaId)) {
            return false;
        }
        $expira = $this->comoUtc($estado['reserva_expira_em'] ?? null);
        if (! $expira instanceof CarbonImmutable || $expira->lte(CarbonImmutable::now()->utc())) {
            $this->marcarReservaExpirada($eventoId, $papel, $reservaId);

            return false;
        }

        return true;
    }

    private function marcarReservaExpirada(int $eventoId, string $papel, string $reservaId): void
    {
        DB::transaction(function () use ($eventoId, $papel, $reservaId): void {
            $evento = EventoOutbox::query()->lockForUpdate()->find($eventoId);
            if (! $evento instanceof EventoOutbox) {
                return;
            }
            $estado = $this->obterEstado($evento, $papel);
            if (! is_array($estado) || ($estado['estado'] ?? '') !== 'enviando' || ! hash_equals((string) ($estado['reserva_id'] ?? ''), $reservaId)) {
                return;
            }
            $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
            $this->marcarTodasIncerto($mensagens);
            $estado['mensagens'] = $mensagens;
            $estado['estado'] = 'desconhecido';
            $estado['motivo'] = 'reserva_expirada_sem_confirmacao';
            unset($estado['reserva_id'], $estado['reserva_expira_em']);
            $this->salvarEstado($evento, $papel, $estado);
            $this->auditar('protocolo.aviso_email_desconhecido', $evento, ['papel' => $papel, 'protocolo' => (string) ($estado['protocolo'] ?? ''), 'resultado' => 'desconhecido', 'motivo' => 'reserva_expirada_sem_confirmacao']);
        });
    }

    private function contaAindaElegivel(int $contaId, string $papel, string $email): bool
    {
        $conta = Usuario::query()->with('pessoa')->find($contaId);
        if (! $conta instanceof Usuario || ! $conta->ativo || ! $conta->pessoa?->ativo) {
            return false;
        }
        if (! hash_equals(hash('sha256', strtolower((string) $conta->getAttribute('email'))), hash('sha256', strtolower($email)))) {
            return false;
        }
        $agora = CarbonImmutable::now()->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $conta->pessoa_id)
            ->where('status', 'ativo')->where('inicio', '<=', $agora)->where('termino', '>', $agora)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $papel)->where('ativo', true))->exists();
    }

    /** @param array<string, mixed> $envio */
    private function cancelarReserva(array $envio, string $motivo): void
    {
        DB::transaction(function () use ($envio, $motivo): void {
            $evento = EventoOutbox::query()->lockForUpdate()->find((int) $envio['evento_id']);
            if (! $evento instanceof EventoOutbox) {
                return;
            }
            $estado = $this->obterEstado($evento, (string) $envio['papel']);
            if (! is_array($estado) || ($estado['estado'] ?? '') !== 'enviando' || ! hash_equals((string) ($estado['reserva_id'] ?? ''), (string) $envio['reserva_id'])) {
                return;
            }
            $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
            foreach ($mensagens as $chave => $m) {
                if (is_array($m) && ($m['resultado'] ?? null) === 'enviando') {
                    $mensagens[$chave]['resultado'] = 'cancelado';
                }
            }
            $estado['mensagens'] = $mensagens;
            $estado['estado'] = 'pendente';
            $estado['motivo'] = $motivo;
            unset($estado['reserva_id'], $estado['reserva_expira_em']);
            $this->salvarEstado($evento, (string) $envio['papel'], $estado);
            $this->auditar('protocolo.aviso_email_nao_enviado', $evento, ['papel' => (string) $envio['papel'], 'destino_hash' => (string) $envio['destino_hash'], 'protocolo' => (string) $envio['protocolo'], 'motivo' => $motivo]);
        });
    }

    private function comoUtc(mixed $valor): ?CarbonImmutable
    {
        if ($valor instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc();
        }
        if (is_string($valor) && $valor !== '') {
            try {
                return CarbonImmutable::parse($valor)->utc();
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $envio */
    private function registrarAceite(array $envio): bool
    {
        return DB::transaction(function () use ($envio): bool {
            $evento = EventoOutbox::query()->lockForUpdate()->find((int) $envio['evento_id']);
            if (! $evento instanceof EventoOutbox) {
                return false;
            }
            $estado = $this->obterEstado($evento, (string) $envio['papel']);
            if (! is_array($estado) || ($estado['estado'] ?? '') !== 'enviando' || ! hash_equals((string) ($estado['reserva_id'] ?? ''), (string) $envio['reserva_id'])) {
                return false;
            }
            $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
            $mensagens[$envio['chave']] = ['resultado' => 'aceito_tecnico', 'destino_hash' => $envio['destino_hash']];
            $estado['mensagens'] = $mensagens;
            $pendente = false;
            $incerto = false;
            foreach ($mensagens as $m) {
                if (is_array($m) && ($m['resultado'] ?? null) === 'enviando') {
                    $pendente = true;
                }
                if (is_array($m) && ($m['resultado'] ?? null) === 'desconhecido') {
                    $incerto = true;
                }
            }
            $atendida = false;
            if ($incerto) {
                $estado['estado'] = 'desconhecido';
                unset($estado['reserva_id'], $estado['reserva_expira_em']);
                $estado['motivo'] = 'resultado_incerto_requer_reconciliacao';
            } elseif (! $pendente) {
                $estado['estado'] = 'atendida';
                unset($estado['reserva_id'], $estado['reserva_expira_em']);
                $estado['motivo'] = 'aceite_tecnico_transporte';
                $estado['evidencia'] = 'aceite_smtp_por_papel';
                $atendida = true;
            }
            $this->salvarEstado($evento, (string) $envio['papel'], $estado);
            $this->auditar('protocolo.aviso_email_aceito', $evento, ['papel' => (string) $envio['papel'], 'destino_hash' => (string) $envio['destino_hash'], 'protocolo' => (string) $envio['protocolo'], 'resultado' => 'aceito_tecnico']);
            if ($atendida) {
                $this->auditar('protocolo.obrigacao_atendida', $evento, ['papel' => (string) $envio['papel'], 'protocolo' => (string) $envio['protocolo'], 'evidencia' => 'aceite_smtp_por_papel']);
            }

            return $atendida;
        });
    }

    /** @param array<string, mixed> $envio */
    private function registrarDesconhecido(array $envio): void
    {
        DB::transaction(function () use ($envio): void {
            $evento = EventoOutbox::query()->lockForUpdate()->find((int) $envio['evento_id']);
            if (! $evento instanceof EventoOutbox) {
                return;
            }
            $estado = $this->obterEstado($evento, (string) $envio['papel']);
            if (! is_array($estado) || ($estado['estado'] ?? '') !== 'enviando' || ! hash_equals((string) ($estado['reserva_id'] ?? ''), (string) $envio['reserva_id'])) {
                return;
            }
            $mensagens = is_array($estado['mensagens'] ?? null) ? $estado['mensagens'] : [];
            $this->marcarTodasIncerto($mensagens);
            unset($estado['reserva_id'], $estado['reserva_expira_em']);
            $estado['mensagens'] = $mensagens;
            $estado['estado'] = 'desconhecido';
            $estado['motivo'] = 'resultado_incerto_requer_reconciliacao';
            $this->salvarEstado($evento, (string) $envio['papel'], $estado);
            $this->auditar('protocolo.aviso_email_desconhecido', $evento, ['papel' => (string) $envio['papel'], 'destino_hash' => (string) $envio['destino_hash'], 'protocolo' => (string) $envio['protocolo'], 'resultado' => 'desconhecido']);
        });
    }

    /** @param array<string, mixed> $mensagens */
    private function marcarTodasIncerto(array &$mensagens): void
    {
        foreach ($mensagens as $chave => $m) {
            if (is_array($m) && ($m['resultado'] ?? null) === 'enviando') {
                $mensagens[$chave]['resultado'] = 'desconhecido';
            }
        }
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
