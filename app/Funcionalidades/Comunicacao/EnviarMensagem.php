<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Funcionalidades\Integracoes\Evolution;
use App\Funcionalidades\Integracoes\ValidarIntegracao;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\EventoOutbox;
use App\Models\GrupoMensagem;
use App\Models\Integracao;
use App\Models\MensagemSaida;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\TentativaMensagem;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Outbox/worker mínimo de mensagens institucionais (Story 4.2).
 * Intenção + trilha na mesma transação; worker revalida autoridade/destino/flag/versão
 * antes do efeito e registra estados honestos sem logar conteúdo/contato.
 */
class EnviarMensagem
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly ValidarIntegracao $validar,
        private readonly Evolution $evolution,
        private readonly VersionarModelo $versionar,
    ) {}

    public function habilitada(): bool
    {
        $registro = Configuracao::query()
            ->where('chave', 'comunicacao.mensagens.habilitada')
            ->orderByDesc('versao')
            ->first();
        if (! $registro instanceof Configuracao) {
            return false;
        }
        $valor = $registro->getAttribute('valor_publicavel');

        return is_array($valor) && ($valor['habilitada'] ?? false) === true;
    }

    public function definirHabilitada(bool $habilitada, Usuario $ator): Configuracao
    {
        return DB::transaction(function () use ($habilitada, $ator): Configuracao {
            $ator = $this->exigirAutoridade($ator);
            $ultimo = Configuracao::query()
                ->where('chave', 'comunicacao.mensagens.habilitada')
                ->orderByDesc('versao')
                ->lockForUpdate()
                ->first();
            $versao = ($ultimo instanceof Configuracao ? (int) $ultimo->versao : 0) + 1;
            $registro = new Configuracao;
            $registro->chave = 'comunicacao.mensagens.habilitada';
            $registro->versao = $versao;
            $registro->setAttribute('valor_publicavel', ['habilitada' => $habilitada]);
            $registro->autor_id = $ator->getKey();
            $registro->criado_em = CarbonImmutable::now()->utc();
            $registro->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.flag_alterada',
                'entidade' => 'configuracoes',
                'entidade_id' => (string) $registro->getKey(),
                'antes' => ['habilitada' => $ultimo instanceof Configuracao ? (bool) (($ultimo->getAttribute('valor_publicavel') ?? [])['habilitada'] ?? false) : false, 'versao' => $ultimo instanceof Configuracao ? (int) $ultimo->versao : 0],
                'depois' => ['habilitada' => $habilitada, 'versao' => $versao],
            ]);

            return $registro->refresh();
        });
    }

    public function integrationPronta(): bool
    {
        $integracao = Integracao::query()->where('chave', ValidarIntegracao::CHAVE_INICIAL)->first();
        if (! $integracao instanceof Integracao || ! $integracao->ativo) {
            return false;
        }
        $endpoint = trim((string) ($integracao->getAttribute('endpoint') ?? ''));
        if ($endpoint === '') {
            return false;
        }

        return $this->validar->credencialAtivaPara($integracao, $endpoint) !== null;
    }

    public function autorizarGrupo(string $nome, string $identificador, string $finalidade, Usuario $ator): GrupoMensagem
    {
        $nome = trim($nome);
        $identificador = trim($identificador);
        $finalidade = trim($finalidade);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new \InvalidArgumentException('Informe um nome de grupo de até 120 caracteres.');
        }
        if (preg_match('/^\d{5,30}(-\d+)?@g\.us$/', $identificador) !== 1) {
            throw new \InvalidArgumentException('Identificador deve ser um grupo WhatsApp homologado (@g.us); números pessoais são rejeitados.');
        }
        if (! in_array($finalidade, (array) config('comunicacao.mensagens.finalidades_grupo', []), true)) {
            throw new \InvalidArgumentException('Finalidade institucional do grupo não permitida.');
        }
        $hash = hash_hmac('sha256', 'grupo:'.$identificador, (string) config('app.key'));

        return DB::transaction(function () use ($nome, $identificador, $finalidade, $hash, $ator): GrupoMensagem {
            $ator = $this->exigirAutoridade($ator);
            $grupo = GrupoMensagem::query()->where('identificador_hash', $hash)->lockForUpdate()->first();
            $novo = ! $grupo instanceof GrupoMensagem;
            if (! $grupo instanceof GrupoMensagem) {
                $grupo = new GrupoMensagem;
                $grupo->identificador_hash = $hash;
            }
            $grupo->nome = $nome;
            $grupo->setAttribute('identificador_cipher', $identificador);
            $grupo->finalidade = $finalidade;
            $grupo->ativo = true;
            $grupo->autorizado_por = $ator->getKey();
            $grupo->autorizado_em = CarbonImmutable::now()->utc();
            $grupo->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => $novo ? 'grupo_mensagem.autorizado' : 'grupo_mensagem.atualizado',
                'entidade' => 'grupos_mensagem',
                'entidade_id' => (string) $grupo->getKey(),
                'depois' => ['grupo_id' => (int) $grupo->getKey(), 'nome' => $nome, 'finalidade' => $finalidade, 'ativo' => true],
            ]);

            return $grupo->refresh();
        });
    }

    public function enviarTesteInstitucional(int $grupoId, Usuario $ator, ?string $chaveIdempotencia = null): MensagemSaida
    {
        if (! $this->habilitada()) {
            throw new MensagemIndisponivelException('Envio de mensagens desabilitado (pendente de homologação operacional).');
        }
        $chave = $chaveIdempotencia !== null ? trim($chaveIdempotencia) : 'teste:'.$grupoId.':'.(string) Str::uuid();
        if (preg_match('/^[A-Za-z0-9:_\-]{16,120}$/', $chave) !== 1) {
            throw new \InvalidArgumentException('Chave de idempotência inválida.');
        }
        $modeloChave = 'teste_institucional_v1';
        $modelo = $this->versionar->conteudoParaNovoEnvio($modeloChave);
        if (str_contains($modelo['conteudo'], '{{')) {
            throw new \InvalidArgumentException('Modelo com variáveis exige contexto autorizado; teste manual aceita apenas modelo fixo sem variáveis.');
        }
        $versao = (int) $modelo['versao'];
        $modeloId = $modelo['modelo_id'] !== null ? (int) $modelo['modelo_id'] : null;
        if (! $this->integrationPronta()) {
            throw new MensagemIndisponivelException('Integração Evolution ativa com credencial confirmada é obrigatória para enviar.');
        }

        $mensagem = DB::transaction(function () use ($grupoId, $ator, $chave, $modeloChave, $versao, $modeloId): MensagemSaida {
            $ator = $this->exigirAutoridade($ator);
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:mensagem:idem:'.$chave]);
            }
            $existente = MensagemSaida::query()->where('chave_idempotencia', $chave)->lockForUpdate()->first();
            if ($existente instanceof MensagemSaida) {
                if ($existente->grupo_id !== $grupoId) {
                    throw new \InvalidArgumentException('Chave de idempotência já usada para outro destino.');
                }

                return $existente;
            }
            $grupo = GrupoMensagem::query()->lockForUpdate()->find($grupoId);
            if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo) {
                throw new \InvalidArgumentException('Destino não autorizado ou inativo.');
            }
            $agora = CarbonImmutable::now()->utc();
            $mensagem = new MensagemSaida;
            $mensagem->grupo_id = $grupo->getKey();
            $mensagem->modelo_id = $modeloId;
            $mensagem->modelo_chave = $modeloChave;
            $mensagem->modelo_versao = $versao;
            $mensagem->dono_modulo = 'comunicacao';
            $mensagem->origem = 'web';
            $mensagem->correlacao = (string) Str::uuid();
            $mensagem->status = 'pendente';
            $mensagem->chave_idempotencia = $chave;
            $mensagem->tentativas = 0;
            $mensagem->agendada_em = $agora;
            $mensagem->atualizado_em = $agora;
            $mensagem->criado_por = $ator->getKey();
            $mensagem->save();

            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => $mensagem->correlacao,
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.intencao_criada',
                'entidade' => 'mensagens_saida',
                'entidade_id' => (string) $mensagem->getKey(),
                'depois' => [
                    'mensagem_id' => (int) $mensagem->getKey(),
                    'grupo_id' => (int) $grupo->getKey(),
                    'modelo_chave' => $modeloChave,
                    'modelo_versao' => $versao,
                    'status' => 'pendente',
                ],
            ]);

            return $mensagem->refresh();
        });

        if ($mensagem->wasRecentlyCreated) {
            Queue::push(new EnviarMensagemJob((int) $mensagem->getKey()));
        }

        return $mensagem;
    }

    public function processarPendentes(int $limite = 50): int
    {
        $this->marcarProcessandoAntigos();
        $agora = CarbonImmutable::now()->utc();
        $ids = MensagemSaida::query()
            ->where('status', 'pendente')
            ->where(fn ($q) => $q->whereNull('agendada_em')->orWhere('agendada_em', '<=', $agora))
            ->where(fn ($q) => $q->whereNull('proxima_tentativa_em')->orWhere('proxima_tentativa_em', '<=', $agora))
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->pluck('id');
        $processadas = 0;
        foreach ($ids as $id) {
            if ($this->processarMensagem((int) $id, 'command') instanceof MensagemSaida) {
                $processadas++;
            }
        }

        return $processadas;
    }

    public function enfileirarPendentes(int $limite = 50): int
    {
        $this->marcarProcessandoAntigos();
        $agora = CarbonImmutable::now()->utc();
        $ids = MensagemSaida::query()
            ->where('status', 'pendente')
            ->where(fn ($q) => $q->whereNull('agendada_em')->orWhere('agendada_em', '<=', $agora))
            ->where(fn ($q) => $q->whereNull('proxima_tentativa_em')->orWhere('proxima_tentativa_em', '<=', $agora))
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->pluck('id');
        $enfileiradas = 0;
        foreach ($ids as $id) {
            Queue::push(new EnviarMensagemJob((int) $id));
            $enfileiradas++;
        }

        return $enfileiradas;
    }

    public function processarMensagem(int $mensagemId, string $atorRef = 'worker'): ?MensagemSaida
    {
        $mensagem = DB::transaction(function () use ($mensagemId): ?MensagemSaida {
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagemId);
            if (! $atual instanceof MensagemSaida || $atual->status !== 'pendente') {
                return null;
            }
            $agora = CarbonImmutable::now()->utc();
            $agendada = $this->comoUtc($atual->agendada_em);
            $proxima = $this->comoUtc($atual->proxima_tentativa_em);
            if (($agendada !== null && $agendada->gt($agora)) || ($proxima !== null && $proxima->gt($agora))) {
                return null;
            }
            $atual->status = 'processando';
            $atual->atualizado_em = $agora;
            $atual->save();

            return $atual->refresh();
        });
        if (! $mensagem instanceof MensagemSaida) {
            return null;
        }

        if (! $this->habilitada() || ! $this->integrationPronta()) {
            return $this->suspender($mensagem, 'Envio desabilitado ou integração/credencial inválida no momento do disparo.', $atorRef);
        }
        $grupo = $mensagem->grupo_id !== null ? GrupoMensagem::query()->find($mensagem->grupo_id) : null;
        $privada = $mensagem->grupo_id === null;
        if ($privada) {
            $destinoPrivado = (string) $mensagem->getAttribute('destinatario_cipher');
            if (preg_match('/^\+?\d{10,15}$/', $destinoPrivado) !== 1) {
                return $this->suspender($mensagem, 'Contato operacional privado ausente ou inválido.', $atorRef);
            }
        } elseif (! $grupo instanceof GrupoMensagem || ! $grupo->ativo || ! $this->grupoValido($grupo)) {
            return $this->suspender($mensagem, 'Destino inativo, revogado ou fora da allowlist no momento do disparo.', $atorRef);
        }
        if (! $this->origemVigente($mensagem, $grupo)) {
            return $this->suspender($mensagem, 'Autoridade de origem ou rotina não vigente no momento do disparo.', $atorRef);
        }
        try {
            $conteudoModelo = $this->versionar->conteudoParaEnvio((string) $mensagem->modelo_chave, $mensagem->modelo_id !== null ? (int) $mensagem->modelo_id : null, (int) $mensagem->modelo_versao);
        } catch (MensagemIndisponivelException) {
            return $this->suspender($mensagem, 'Versão/modelo aprovado não está mais vigente no momento do disparo.', $atorRef);
        }
        if ($mensagem->rotina_id === null && (string) $mensagem->origem === 'evento' && $this->avisoProtocoloSanitizado($mensagem)) {
            try {
                $ctxProt = $mensagem->getAttribute('contexto_cifrado');
                if (! is_array($ctxProt) || ! isset($ctxProt['protocolo'], $ctxProt['categoria'])) {
                    return $this->suspender($mensagem, 'Aviso de protocolo sem contexto sanitizado; suspenso.', $atorRef);
                }
                $conteudoModelo = $this->versionar->renderizarComContexto($conteudoModelo, [
                    'nome_grupo' => $grupo instanceof GrupoMensagem ? (string) $grupo->nome : (string) config('app.name'),
                    'protocolo' => (string) $ctxProt['protocolo'],
                    'prazo' => '—',
                    'categoria' => (string) $ctxProt['categoria'],
                    'link_portal' => rtrim((string) config('app.url'), '/').(string) config('comunicacao.avisos_protocolo.caminho_caixa', '/admin/avisos-protocolo'),
                ]);
            } catch (\Throwable) {
                return $this->suspender($mensagem, 'Variável de modelo sem contexto autorizado; aviso suspenso.', $atorRef);
            }
        }
        if ($mensagem->rotina_id !== null) {
            try {
                $rotinaRender = RotinaProgramada::query()->find($mensagem->rotina_id);
                $ctxRender = $mensagem->getAttribute('contexto_cifrado');
                if ($rotinaRender instanceof RotinaProgramada && (string) $rotinaRender->chave === ProgramarDivulgacao::CHAVE_ROTINA) {
                    $oco = is_array($ctxRender) && isset($ctxRender['ocorrencia_id']) ? OcorrenciaReuniao::query()->find((int) $ctxRender['ocorrencia_id']) : null;
                    $inicioUtc = $oco instanceof OcorrenciaReuniao ? $this->comoUtc($oco->getAttribute('inicio_utc')) : null;
                    $inicioLocal = $inicioUtc instanceof CarbonImmutable ? $inicioUtc->setTimezone('America/Bahia')->format('d/m/Y H:i') : '';
                    $conteudoModelo = $this->versionar->renderizarComContexto($conteudoModelo, [
                        'nome_grupo' => $grupo instanceof GrupoMensagem ? (string) $grupo->nome : (string) config('app.name'),
                        'protocolo' => 'REU-'.($oco instanceof OcorrenciaReuniao ? (int) $oco->getKey() : 0),
                        'prazo' => $inicioLocal,
                        'categoria' => 'divulgacao',
                        'link_portal' => (string) config('app.url'),
                    ]);
                } else {
                    $desig = is_array($ctxRender) && isset($ctxRender['designacao_id']) ? DesignacaoServico::query()->find((int) $ctxRender['designacao_id']) : null;
                    $prazo = $desig instanceof DesignacaoServico ? CarbonImmutable::parse((string) ($desig->termino ?? $desig->getAttribute('encerrada_em') ?? ''))->setTimezone('America/Bahia')->format('d/m/Y') : '';
                    $conteudoModelo = $this->versionar->renderizarComContexto($conteudoModelo, [
                        'nome_grupo' => $grupo instanceof GrupoMensagem ? (string) $grupo->nome : (string) config('app.name'),
                        'protocolo' => 'LEMB-'.($desig instanceof DesignacaoServico ? (int) $desig->getKey() : 0),
                        'prazo' => $prazo,
                        'categoria' => 'lembrete_mandato',
                        'link_portal' => (string) config('app.url'),
                    ]);
                }
            } catch (\Throwable) {
                return $this->suspender($mensagem, 'Variável de modelo sem contexto autorizado; aviso suspenso.', $atorRef);
            }
        }

        $reserva = $this->reservarCapacidade($mensagem);
        if ($reserva['motivo'] !== null) {
            return $this->adiar($mensagem, $reserva['motivo'], $reserva['segundos'], $atorRef, $reserva['acao']);
        }
        $tentativaId = $reserva['tentativa_id'];

        $destino = $privada ? (string) $mensagem->getAttribute('destinatario_cipher') : (string) $grupo->getAttribute('identificador_cipher');
        $resultado = $this->evolution->enviarTexto($destino, $conteudoModelo, (string) $mensagem->correlacao);

        return DB::transaction(function () use ($mensagem, $resultado, $atorRef, $tentativaId): MensagemSaida {
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagem->getKey());
            if (! $atual instanceof MensagemSaida || $atual->status !== 'processando') {
                return $mensagem;
            }
            $agora = CarbonImmutable::now()->utc();
            $atual->atualizado_em = $agora;
            $estado = (string) $resultado['estado'];
            if (in_array($estado, ['falha', 'desconhecido'], true)) {
                $atual->falha_provedor_em = $agora;
            }
            if ($estado === 'aceito_tecnico') {
                $atual->status = 'aceito_tecnico';
                $atual->externo_id = $resultado['externo_id'] ?? null;
                $atual->erro_redigido = null;
                $atual->proxima_tentativa_em = null;
            } elseif ($estado === 'desconhecido') {
                $atual->status = 'desconhecido';
                $atual->erro_redigido = mb_substr((string) ($resultado['erro_redigido'] ?? 'Resultado incerto; reconciliar antes de repetir.'), 0, 500);
                $atual->proxima_tentativa_em = null;
            } else {
                $max = max(1, (int) config('comunicacao.mensagens.max_tentativas', 3));
                $retryable = (bool) $resultado['retryable'];
                if ($retryable && (int) $atual->tentativas < $max) {
                    $atual->status = 'pendente';
                    $backoff = (array) config('comunicacao.mensagens.backoff_segundos', [30, 120, 600]);
                    $indice = min(max(0, (int) $atual->tentativas - 1), max(0, count($backoff) - 1));
                    $atual->proxima_tentativa_em = $agora->addSeconds(max(1, (int) ($backoff[$indice] ?? 30)));
                } else {
                    $atual->status = 'falha';
                    $atual->proxima_tentativa_em = null;
                }
                $atual->erro_redigido = mb_substr((string) ($resultado['erro_redigido'] ?? 'Falha no provedor.'), 0, 500);
            }
            $atual->save();
            $tentativa = $tentativaId !== null ? TentativaMensagem::query()->lockForUpdate()->find($tentativaId) : null;
            if ($tentativa instanceof TentativaMensagem) {
                $tentativa->resultado = $estado;
                $tentativa->falha_provedor = in_array($estado, ['falha', 'desconhecido'], true);
                $tentativa->save();
            }

            $this->auditoria->registrar([
                'ator_tipo' => 'job',
                'ator_referencia' => 'worker:'.$atorRef,
                'correlacao_id' => (string) $atual->correlacao,
                'origem' => $atorRef,
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.resultado',
                'entidade' => 'mensagens_saida',
                'entidade_id' => (string) $atual->getKey(),
                'depois' => [
                    'mensagem_id' => (int) $atual->getKey(),
                    'status' => $atual->status,
                    'tentativas' => (int) $atual->tentativas,
                    'http_status' => $resultado['http_status'] ?? null,
                    'externo_id' => $atual->externo_id,
                ],
            ]);

            return $atual->refresh();
        });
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
                throw new \InvalidArgumentException('Resultado desconhecido exige reconciliação da evidência; retry cego bloqueado.');
            }
            if ($atual->status !== 'falha') {
                throw new \InvalidArgumentException('Somente mensagens com falha definitiva podem ser reprocessadas.');
            }
            $atual->status = 'pendente';
            $atual->erro_redigido = null;
            $atual->proxima_tentativa_em = null;
            $atual->atualizado_em = CarbonImmutable::now()->utc();
            $atual->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) $atual->correlacao,
                'origem' => 'web',
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.reprocessada',
                'entidade' => 'mensagens_saida',
                'entidade_id' => (string) $atual->getKey(),
                'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => 'pendente', 'tentativas' => (int) $atual->tentativas],
            ]);

            return $atual->refresh();
        });
        Queue::push(new EnviarMensagemJob((int) $mensagem->getKey()));

        return $mensagem;
    }

    /** @return list<array<string, mixed>> */
    public function listarSanitizado(int $limite = 100): array
    {
        $mensagens = MensagemSaida::query()->with('grupo:id,nome,finalidade,ativo')->orderByDesc('id')->limit($limite)->get();
        $saida = [];
        foreach ($mensagens as $m) {
            $saida[] = [
                'id' => (int) $m->getKey(),
                'grupo' => $m->grupo instanceof GrupoMensagem ? ['nome' => $m->grupo->nome, 'finalidade' => $m->grupo->finalidade] : null,
                'modelo_chave' => (string) $m->modelo_chave,
                'modelo_versao' => (int) $m->modelo_versao,
                'origem' => (string) $m->origem,
                'status' => (string) $m->status,
                'tentativas' => (int) $m->tentativas,
                'correlacao' => (string) $m->correlacao,
                'erro_redigido' => $m->erro_redigido,
                'externo_id' => $m->externo_id,
                'proxima_tentativa_em' => $this->comoUtc($m->proxima_tentativa_em)?->toIso8601String(),
                'atualizado_em' => $this->comoUtc($m->atualizado_em)?->toIso8601String(),
            ];
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    public function gruposSanitizados(): array
    {
        return GrupoMensagem::query()->orderBy('id')->limit(200)->get()->map(fn (GrupoMensagem $g): array => [
            'id' => (int) $g->getKey(),
            'nome' => (string) $g->nome,
            'finalidade' => (string) $g->finalidade,
            'ativo' => (bool) $g->ativo,
            'autorizado_em' => $this->comoUtc($g->autorizado_em)?->toIso8601String(),
        ])->all();
    }

    /** @return array{motivo: ?string, segundos: int, acao: ?string, tentativa_id: ?int} */
    private function reservarCapacidade(MensagemSaida $mensagem): array
    {
        return DB::transaction(function () use ($mensagem): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:mensagens:limite']);
            }
            $agora = CarbonImmutable::now()->utc();
            $limiteMinuto = max(1, (int) config('comunicacao.mensagens.rate_limit_por_minuto', 20));
            $recentes = TentativaMensagem::query()
                ->where('iniciada_em', '>=', $agora->subMinute())
                ->count();
            if ($recentes >= $limiteMinuto) {
                return ['motivo' => 'Limite de envio por minuto atingido; nova tentativa agendada.', 'segundos' => 60, 'acao' => 'mensagem.limitada', 'tentativa_id' => null];
            }
            $circuitoFalhas = max(1, (int) config('comunicacao.mensagens.circuit_breaker_falhas', 5));
            $circuitoJanela = max(60, (int) config('comunicacao.mensagens.circuit_breaker_segundos', 300));
            $falhas = TentativaMensagem::query()
                ->where('falha_provedor', true)
                ->where('iniciada_em', '>=', $agora->subSeconds($circuitoJanela))
                ->count();
            if ($falhas >= $circuitoFalhas) {
                return ['motivo' => 'Circuito do provedor aberto após falhas repetidas; aguardando janela.', 'segundos' => $circuitoJanela, 'acao' => 'mensagem.circuito_aberto', 'tentativa_id' => null];
            }
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagem->getKey());
            if (! $atual instanceof MensagemSaida) {
                return ['motivo' => 'Mensagem não encontrada.', 'segundos' => 60, 'acao' => 'mensagem.limitada', 'tentativa_id' => null];
            }
            $tentativa = new TentativaMensagem;
            $tentativa->mensagem_id = $atual->getKey();
            $tentativa->tentativa = (int) $atual->tentativas + 1;
            $tentativa->iniciada_em = $agora;
            $tentativa->resultado = 'em_andamento';
            $tentativa->falha_provedor = false;
            $tentativa->save();
            $atual->tentativas = (int) $atual->tentativas + 1;
            $atual->ultima_tentativa_provedor_em = $agora;
            $atual->falha_provedor_em = null;
            $atual->atualizado_em = $agora;
            $atual->save();

            return ['motivo' => null, 'segundos' => 0, 'acao' => null, 'tentativa_id' => (int) $tentativa->getKey()];
        });
    }

    private function grupoValido(GrupoMensagem $grupo): bool
    {
        $identificador = (string) $grupo->getAttribute('identificador_cipher');

        return preg_match('/^\d{5,30}(-\d+)?@g\.us$/', $identificador) === 1
            && in_array((string) $grupo->finalidade, (array) config('comunicacao.mensagens.finalidades_grupo', []), true);
    }

    private function avisoProtocoloSanitizado(MensagemSaida $mensagem): bool
    {
        $ctx = $mensagem->getAttribute('contexto_cifrado');

        return is_array($ctx) && isset($ctx['evento_id'], $ctx['protocolo'], $ctx['categoria']);
    }

    private function origemVigente(MensagemSaida $mensagem, ?GrupoMensagem $grupo): bool
    {
        if ($mensagem->rotina_id !== null) {
            $rotina = RotinaProgramada::query()->find($mensagem->rotina_id);
            if (! $rotina instanceof RotinaProgramada || ! $rotina->ativo) {
                return false;
            }
            if ($mensagem->origem_versao === null || (int) $rotina->versao !== (int) $mensagem->origem_versao) {
                return false;
            }
            if ($rotina->modelo_chave === null || $rotina->modelo_chave !== $mensagem->modelo_chave) {
                return false;
            }
            if ((string) $rotina->chave === ProgramarDivulgacao::CHAVE_ROTINA) {
                if (! $grupo instanceof GrupoMensagem || (string) $grupo->finalidade !== 'servico') {
                    return false;
                }
                $destinoRotina = $rotina->getAttribute('destino_ref_cipher');
                if (! is_string($destinoRotina) || $destinoRotina === '' || ! hash_equals($destinoRotina, (string) $grupo->getAttribute('identificador_cipher'))) {
                    return false;
                }
                $ctxDiv = $mensagem->getAttribute('contexto_cifrado');
                if (! is_array($ctxDiv) || ! isset($ctxDiv['ocorrencia_id'], $ctxDiv['ocorrencia_versao'], $ctxDiv['inicio_utc'], $ctxDiv['antecedencia_minutos'])) {
                    return false;
                }
                $ocorrencia = OcorrenciaReuniao::query()->find((int) $ctxDiv['ocorrencia_id']);
                if (! $ocorrencia instanceof OcorrenciaReuniao || (string) $ocorrencia->estado !== 'ativa' || (int) $ocorrencia->versao !== (int) $ctxDiv['ocorrencia_versao']) {
                    return false;
                }
                $inicioOco = $this->comoUtc($ocorrencia->getAttribute('inicio_utc'));
                if (! $inicioOco instanceof CarbonImmutable) {
                    return false;
                }
                if ($inicioOco->toIso8601String() !== (string) $ctxDiv['inicio_utc']) {
                    return false;
                }
                $agora = CarbonImmutable::now()->utc();
                $disparo = $inicioOco->subMinutes((int) $ctxDiv['antecedencia_minutos']);
                $tolerancia = max(1, (int) ($ctxDiv['tolerancia_atraso_minutos'] ?? config('comunicacao.divulgacoes.tolerancia_atraso_minutos', 1)));
                $limiteAtraso = $disparo->addMinutes($tolerancia);

                return $agora->gte($disparo) && $agora->lt($inicioOco) && $agora->lt($limiteAtraso);
            }
            if ($grupo instanceof GrupoMensagem) {
                $destinoRotina = $rotina->getAttribute('destino_ref_cipher');
                if ((string) $grupo->finalidade !== 'servico' || ! is_string($destinoRotina) || $destinoRotina === '' || ! hash_equals($destinoRotina, (string) $grupo->getAttribute('identificador_cipher'))) {
                    return false;
                }
            } else {
                $agendaRotina = $rotina->getAttribute('agenda');
                if (! is_array($agendaRotina) || ($agendaRotina['contato_operacional'] ?? false) !== true) {
                    return false;
                }
            }
            $contexto = $mensagem->getAttribute('contexto_cifrado');
            if (! is_array($contexto) || ! isset($contexto['designacao_id'], $contexto['marco'])) {
                return false;
            }
            $designacao = DesignacaoServico::query()->with('pessoa')->find((int) $contexto['designacao_id']);
            if (! $designacao instanceof DesignacaoServico || ! $designacao->pessoa instanceof Pessoa || ! $designacao->pessoa->ativo) {
                return false;
            }
            $marco = (string) $contexto['marco'];
            $hoje = CarbonImmutable::now('America/Bahia')->startOfDay();
            if ($marco === 'conclusao') {
                if ((string) $designacao->status !== 'concluido' || $designacao->encerrada_em === null) {
                    return false;
                }
                $encerradaDia = CarbonImmutable::parse((string) $designacao->getAttribute('encerrada_em'))->setTimezone('America/Bahia')->startOfDay();
                if (! $encerradaDia->equalTo($hoje)) {
                    return false;
                }
            } else {
                if (preg_match('/^\d+$/', $marco) !== 1 || ! in_array((int) $marco, ProgramarLembretes::MARCOS, true)) {
                    return false;
                }
                if ((string) $designacao->status !== 'ativo' || trim((string) ($designacao->termino ?? '')) === '') {
                    return false;
                }
                $terminoDia = CarbonImmutable::parse((string) $designacao->getAttribute('termino'))->setTimezone('America/Bahia')->startOfDay();
                if ($terminoDia->lt($hoje) || ! $terminoDia->subDays((int) $marco)->equalTo($hoje)) {
                    return false;
                }
            }
            if ($grupo instanceof GrupoMensagem) {
                return true;
            }
            $consentimento = Configuracao::query()->where('chave', 'lembrete.consent.'.$designacao->pessoa_id)->orderByDesc('versao')->first();
            $valorConsent = $consentimento instanceof Configuracao ? $consentimento->getAttribute('valor_publicavel') : null;
            if (! is_array($valorConsent) || ($valorConsent['autorizado'] ?? false) !== true) {
                return false;
            }
            $telefone = (string) ($designacao->pessoa->getAttribute('telefone_cipher') ?? '');

            return $telefone !== '' && hash_equals($telefone, (string) $mensagem->getAttribute('destinatario_cipher'));
        }
        if ($mensagem->origem === 'evento' && $this->avisoProtocoloSanitizado($mensagem)) {
            if (! (bool) config('comunicacao.avisos_protocolo.habilitado', false)) {
                return false;
            }
            if (! $grupo instanceof GrupoMensagem || (string) $grupo->finalidade !== 'mesa') {
                return false;
            }
            $ctxProt = $mensagem->getAttribute('contexto_cifrado');
            if (! is_array($ctxProt) || ! isset($ctxProt['evento_id'], $ctxProt['protocolo'], $ctxProt['categoria'])) {
                return false;
            }
            $eventoProt = EventoOutbox::query()->find((int) $ctxProt['evento_id']);

            return $eventoProt instanceof EventoOutbox && (string) $eventoProt->tipo === ReceberSolicitacao::TIPO_EVENTO;
        }
        if ($mensagem->origem === 'evento') {
            if ($mensagem->evento_id === null || $mensagem->papel === null || $mensagem->origem_versao === null) {
                return false;
            }
            $evento = EventoOutbox::query()->find($mensagem->evento_id);
            if (! $evento instanceof EventoOutbox || (string) $evento->versao_contrato !== (string) $mensagem->origem_versao) {
                return false;
            }
            if ((string) $evento->finalidade !== (string) $grupo->finalidade) {
                return false;
            }
            $intencoes = $evento->getAttribute('intencoes');
            if (! is_array($intencoes)) {
                return false;
            }
            foreach ($intencoes as $intencao) {
                if (is_array($intencao)
                    && ($intencao['papel'] ?? null) === $mensagem->papel
                    && hash_equals((string) ($intencao['chave'] ?? ''), (string) $mensagem->chave_idempotencia)) {
                    return true;
                }
            }

            return false;
        }
        if ($mensagem->origem === 'web' && $mensagem->criado_por !== null) {
            $usuario = Usuario::query()->with('pessoa')->find($mensagem->criado_por);
            if (! $usuario instanceof Usuario || ! $usuario->ativo || ! $usuario->pessoa?->ativo) {
                return false;
            }

            return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_comunicacao', null, 'gestao_completa');
        }

        return false;
    }

    private function suspender(MensagemSaida $mensagem, string $motivo, string $atorRef): MensagemSaida
    {
        return DB::transaction(function () use ($mensagem, $motivo, $atorRef): MensagemSaida {
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagem->getKey());
            if (! $atual instanceof MensagemSaida) {
                return $mensagem;
            }
            $atual->status = 'suspenso';
            $atual->erro_redigido = mb_substr($motivo, 0, 500);
            $atual->proxima_tentativa_em = null;
            $atual->atualizado_em = CarbonImmutable::now()->utc();
            $atual->save();
            $this->auditoria->registrar([
                'ator_tipo' => 'job',
                'ator_referencia' => 'worker:'.$atorRef,
                'correlacao_id' => (string) $atual->correlacao,
                'origem' => $atorRef,
                'modulo' => 'comunicacao',
                'acao' => 'mensagem.suspensa',
                'entidade' => 'mensagens_saida',
                'entidade_id' => (string) $atual->getKey(),
                'justificativa' => $motivo,
                'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => 'suspenso', 'tentativas' => (int) $atual->tentativas],
            ]);

            return $atual->refresh();
        });
    }

    private function adiar(MensagemSaida $mensagem, string $motivo, int $segundos, string $atorRef, string $acaoAuditoria): MensagemSaida
    {
        return DB::transaction(function () use ($mensagem, $motivo, $segundos, $atorRef, $acaoAuditoria): MensagemSaida {
            $atual = MensagemSaida::query()->lockForUpdate()->find($mensagem->getKey());
            if (! $atual instanceof MensagemSaida) {
                return $mensagem;
            }
            $agora = CarbonImmutable::now()->utc();
            $atual->status = 'pendente';
            $atual->erro_redigido = mb_substr($motivo, 0, 500);
            $atual->proxima_tentativa_em = $agora->addSeconds($segundos);
            $atual->atualizado_em = $agora;
            $atual->save();
            $this->auditoria->registrar([
                'ator_tipo' => 'job',
                'ator_referencia' => 'worker:'.$atorRef,
                'correlacao_id' => (string) $atual->correlacao,
                'origem' => $atorRef,
                'modulo' => 'comunicacao',
                'acao' => $acaoAuditoria,
                'entidade' => 'mensagens_saida',
                'entidade_id' => (string) $atual->getKey(),
                'justificativa' => $motivo,
                'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => 'pendente', 'proxima_tentativa_em' => $this->comoUtc($atual->proxima_tentativa_em)?->toIso8601String()],
            ]);

            return $atual->refresh();
        });
    }

    private function marcarProcessandoAntigos(): void
    {
        $limite = CarbonImmutable::now()->utc()->subMinutes(5);
        $antigos = MensagemSaida::query()
            ->where('status', 'processando')
            ->where('atualizado_em', '<', $limite)
            ->limit(50)
            ->pluck('id');
        foreach ($antigos as $id) {
            DB::transaction(function () use ($id): void {
                $atual = MensagemSaida::query()->lockForUpdate()->find($id);
                if (! $atual instanceof MensagemSaida || $atual->status !== 'processando') {
                    return;
                }
                $atual->status = 'desconhecido';
                $atual->erro_redigido = 'Processamento interrompido antes do registro da resposta; reconciliar antes de repetir.';
                $atual->atualizado_em = CarbonImmutable::now()->utc();
                $atual->save();
                TentativaMensagem::query()
                    ->where('mensagem_id', $atual->getKey())
                    ->where('resultado', 'em_andamento')
                    ->update(['resultado' => 'desconhecido', 'falha_provedor' => true]);
                $this->auditoria->registrar([
                    'ator_tipo' => 'job',
                    'ator_referencia' => 'worker:recuperacao',
                    'correlacao_id' => (string) $atual->correlacao,
                    'origem' => 'worker',
                    'modulo' => 'comunicacao',
                    'acao' => 'mensagem.incerta_por_reinicio',
                    'entidade' => 'mensagens_saida',
                    'entidade_id' => (string) $atual->getKey(),
                    'depois' => ['mensagem_id' => (int) $atual->getKey(), 'status' => 'desconhecido'],
                ]);
            });
        }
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

    private function exigirAutoridade(Usuario $ator): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_comunicacao', null, 'gestao_completa');
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }
}
