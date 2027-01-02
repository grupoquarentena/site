<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\Configuracao;
use App\Models\DesignacaoServico;
use App\Models\ExecucaoRotina;
use App\Models\GrupoMensagem;
use App\Models\MensagemSaida;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/** Lembretes de mandato (Story 4.4): marcos D2 em America/Bahia/UTC, reserva idempotente e revalidação. */
class ProgramarLembretes
{
    public const CHAVE_ROTINA = 'lembretes_mandato';

    public const MARCOS = [90, 60, 30, 15, 7, 3, 2, 1];

    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly Capacidades $capacidades,
        private readonly VersionarModelo $versionar,
        private readonly EnviarMensagem $mensagens,
    ) {}

    public function rotina(): ?RotinaProgramada
    {
        $r = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->first();

        return $r instanceof RotinaProgramada ? $r : null;
    }

    /** @param list<int> $marcos */
    public function configurar(array $marcos, ?int $grupoId, bool $contatoOperacional, bool $contatoAutorizado, string $modeloChave, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        $marcos = array_values(array_unique(array_map('intval', $marcos)));
        if ($marcos === [] || array_diff($marcos, self::MARCOS) !== []) {
            throw new \InvalidArgumentException('Marcos permitidos: 90, 60, 30, 15, 7, 3, 2 e 1 dias.');
        }
        rsort($marcos);
        if (preg_match('/^[a-z0-9_]{3,80}$/', $modeloChave) !== 1) {
            throw new \InvalidArgumentException('Chave de modelo inválida.');
        }
        try {
            $modelo = $this->versionar->conteudoParaNovoEnvio($modeloChave);
        } catch (MensagemIndisponivelException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        if ($modelo['modelo_id'] === null) {
            throw new \InvalidArgumentException('Lembretes exigem modelo próprio aprovado no catálogo, não o modelo legado de teste.');
        }
        $grupo = null;
        if ($grupoId !== null) {
            $grupo = GrupoMensagem::query()->find($grupoId);
            if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo || (string) $grupo->finalidade !== 'servico') {
                throw new \InvalidArgumentException('Lembretes exigem grupo autorizado com finalidade serviço.');
            }
        }
        if ($contatoOperacional && ! $contatoAutorizado) {
            throw new \InvalidArgumentException('Contato operacional exige autorização/consentimento próprio.');
        }

        return DB::transaction(function () use ($marcos, $grupo, $contatoOperacional, $contatoAutorizado, $modeloChave, $versaoEsperada, $ator): RotinaProgramada {
            $ator = $this->exigirAutoridade($ator);
            $rotina = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->lockForUpdate()->first();
            if (! $rotina instanceof RotinaProgramada) {
                if ($versaoEsperada !== 0) {
                    throw new ConflitoRevisaoException('Rotina inexistente para a revisão informada.');
                }
                $rotina = new RotinaProgramada;
                $rotina->chave = self::CHAVE_ROTINA;
                $rotina->nome = 'Lembretes de mandato';
                $rotina->ativo = false;
                $rotina->dono_modulo = 'comunicacao';
                $rotina->versao = 0;
            } elseif ((int) $rotina->versao !== $versaoEsperada) {
                throw new ConflitoRevisaoException('Rotina alterada por outra sessão. Recarregue antes de salvar.');
            }
            $rotina->setAttribute('agenda', ['marcos' => $marcos, 'grupo_id' => $grupo?->getKey(), 'contato_operacional' => $contatoOperacional, 'contato_autorizado' => $contatoAutorizado, 'modelo_chave' => $modeloChave]);
            $rotina->modelo_chave = $modeloChave;
            $rotina->setAttribute('destino_ref_cipher', $grupo instanceof GrupoMensagem ? (string) $grupo->getAttribute('identificador_cipher') : null);
            $rotina->versao = (int) $rotina->versao + 1;
            $rotina->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'lembrete.configurado', 'entidade' => 'rotinas_programadas',
                'entidade_id' => (string) $rotina->getKey(),
                'depois' => ['rotina_id' => (int) $rotina->getKey(), 'versao' => (int) $rotina->versao, 'marcos' => $marcos, 'grupo_id' => $grupo?->getKey(), 'contato_operacional' => $contatoOperacional, 'contato_autorizado' => $contatoAutorizado, 'modelo_chave' => $modeloChave],
            ]);

            return $rotina->refresh();
        });
    }

    public function habilitar(bool $habilitada, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        return DB::transaction(function () use ($habilitada, $versaoEsperada, $ator): RotinaProgramada {
            $ator = $this->exigirAutoridade($ator);
            $rotina = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->lockForUpdate()->first();
            if (! $rotina instanceof RotinaProgramada) {
                throw new \InvalidArgumentException('Configure a rotina antes de habilitar.');
            }
            if ((int) $rotina->versao !== $versaoEsperada) {
                throw new ConflitoRevisaoException('Rotina alterada por outra sessão. Recarregue.');
            }
            $agenda = $rotina->getAttribute('agenda');
            if ($habilitada && (! is_array($agenda) || ($agenda['marcos'] ?? []) === [])) {
                throw new \InvalidArgumentException('Rotina sem marcos configurados.');
            }
            $rotina->ativo = $habilitada;
            $rotina->proxima_execucao = $habilitada ? CarbonImmutable::now()->utc() : null;
            $rotina->versao = (int) $rotina->versao + 1;
            $rotina->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => $habilitada ? 'lembrete.habilitado' : 'lembrete.desabilitado',
                'entidade' => 'rotinas_programadas', 'entidade_id' => (string) $rotina->getKey(),
                'depois' => ['rotina_id' => (int) $rotina->getKey(), 'ativo' => $habilitada, 'versao' => (int) $rotina->versao],
            ]);

            return $rotina->refresh();
        });
    }

    public function registrarConsentimento(int $pessoaId, bool $autorizado, Usuario $ator): void
    {
        DB::transaction(function () use ($pessoaId, $autorizado, $ator): void {
            $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
            $pessoa = Pessoa::query()->lockForUpdate()->find($pessoaId);
            if (! $atual instanceof Usuario || ! $pessoa instanceof Pessoa || (int) $atual->pessoa_id !== $pessoaId) {
                throw new AuthorizationException('Somente o próprio titular pode registrar ou retirar este consentimento.');
            }
            if (! $atual->ativo || ! $pessoa->ativo) {
                throw new AuthorizationException('Titular sem autoridade vigente para registrar consentimento.');
            }
            $chave = 'lembrete.consent.'.$pessoaId;
            $ultimo = Configuracao::query()->where('chave', $chave)->orderByDesc('versao')->lockForUpdate()->first();
            $versao = ($ultimo instanceof Configuracao ? (int) $ultimo->versao : 0) + 1;
            $agora = CarbonImmutable::now()->utc();
            $registro = new Configuracao;
            $registro->chave = $chave;
            $registro->versao = $versao;
            $registro->setAttribute('valor_publicavel', [
                'autorizado' => $autorizado,
                'origem' => 'autoatendimento',
                'pessoa_id' => $pessoaId,
                'usuario_id' => (int) $atual->getKey(),
                'registrado_em' => $agora->toIso8601String(),
            ]);
            $registro->autor_id = $atual->getKey();
            $registro->criado_em = $agora;
            $registro->save();
            $this->auditoria->registrar([
                'usuario_id' => $atual->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => 'lembrete.consentimento_alterado',
                'entidade' => 'configuracoes', 'entidade_id' => (string) $registro->getKey(),
                'depois' => ['pessoa_id' => $pessoaId, 'autorizado' => $autorizado, 'versao' => $versao, 'origem' => 'autoatendimento'],
            ]);
        });
    }

    public function consentimentoVigente(Pessoa $pessoa): bool
    {
        $registro = Configuracao::query()->where('chave', 'lembrete.consent.'.$pessoa->getKey())->orderByDesc('versao')->first();
        $valor = $registro instanceof Configuracao ? $registro->getAttribute('valor_publicavel') : null;
        if (! is_array($valor) || ($valor['autorizado'] ?? false) !== true || ($valor['origem'] ?? '') !== 'autoatendimento') {
            return false;
        }
        if ((int) ($valor['pessoa_id'] ?? 0) !== (int) $pessoa->getKey() || ! isset($valor['usuario_id'])) {
            return false;
        }
        $usuario = Usuario::query()->find((int) $valor['usuario_id']);

        return $usuario instanceof Usuario && $usuario->ativo && (int) $usuario->pessoa_id === (int) $pessoa->getKey();
    }

    /** @return array{autorizado: bool, versao: int, registrado_em: ?string} */
    public function consentimentoDoTitular(Pessoa $pessoa): array
    {
        $registro = Configuracao::query()->where('chave', 'lembrete.consent.'.$pessoa->getKey())->orderByDesc('versao')->first();
        $valor = $registro instanceof Configuracao ? $registro->getAttribute('valor_publicavel') : null;
        $ativo = $this->consentimentoVigente($pessoa);

        return [
            'autorizado' => $ativo,
            'versao' => $registro instanceof Configuracao ? (int) $registro->versao : 0,
            'registrado_em' => is_array($valor) && is_string($valor['registrado_em'] ?? null) ? $valor['registrado_em'] : null,
        ];
    }

    /** @return array{execucao_id: int, criadas: int, pendencias: int} */
    public function executar(string $atorRef = 'scheduler'): array
    {
        $agora = CarbonImmutable::now()->utc();
        $execucao = new ExecucaoRotina;
        $execucao->rotina_chave = self::CHAVE_ROTINA;
        $execucao->iniciada_em = $agora;
        $execucao->status = 'em_execucao';
        $execucao->correlacao = (string) Str::uuid();
        $execucao->heartbeat_em = $agora;
        $execucao->rotina_id = $this->rotina()?->getKey();
        $execucao->save();
        $jobs = [];
        try {
            $resultado = DB::transaction(function () use ($atorRef, $execucao, &$jobs): array {
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:lembretes:execucao']);
                }
                $rotina = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->lockForUpdate()->first();
                if (! $rotina instanceof RotinaProgramada || ! $rotina->ativo) {
                    $execucao->terminada_em = CarbonImmutable::now()->utc();
                    $execucao->heartbeat_em = $execucao->terminada_em;
                    $execucao->status = 'sucesso';
                    $execucao->erro_redigido = 'Rotina ausente ou desabilitada; nenhum lembrete programado.';
                    $execucao->save();

                    return ['execucao_id' => (int) $execucao->getKey(), 'criadas' => 0, 'pendencias' => 0];
                }
                $agenda = $rotina->getAttribute('agenda');
                if (! is_array($agenda)) {
                    throw new \InvalidArgumentException('Agenda da rotina inválida.');
                }
                $marcos = array_map('intval', (array) ($agenda['marcos'] ?? []));
                $grupoId = isset($agenda['grupo_id']) ? (int) $agenda['grupo_id'] : null;
                $contatoOp = ($agenda['contato_operacional'] ?? false) === true;
                $modeloChave = (string) ($agenda['modelo_chave'] ?? '');
                if ($modeloChave === '') {
                    throw new \InvalidArgumentException('Rotina sem modelo aprovado configurado.');
                }
                $modelo = $this->versionar->conteudoParaNovoEnvio($modeloChave);
                $hoje = CarbonImmutable::now('America/Bahia')->startOfDay();
                $criadas = 0;
                $pendencias = 0;
                $designacoes = DesignacaoServico::query()->with('pessoa')->whereIn('status', ['ativo', 'concluido'])->get();
                foreach ($designacoes as $designacao) {
                    $marcosDevidos = [];
                    if ((string) $designacao->status === 'ativo' && trim((string) ($designacao->termino ?? '')) !== '') {
                        $terminoDia = CarbonImmutable::parse((string) $designacao->getAttribute('termino'))->setTimezone('America/Bahia')->startOfDay();
                        if ($terminoDia->gte($hoje)) {
                            foreach ($marcos as $marco) {
                                if ($terminoDia->subDays($marco)->equalTo($hoje)) {
                                    $marcosDevidos[] = (string) $marco;
                                }
                            }
                        }
                    } elseif ((string) $designacao->status === 'concluido' && $designacao->encerrada_em !== null) {
                        $encerradaDia = CarbonImmutable::parse((string) $designacao->getAttribute('encerrada_em'))->setTimezone('America/Bahia')->startOfDay();
                        if ($encerradaDia->equalTo($hoje)) {
                            $marcosDevidos[] = 'conclusao';
                        }
                    }
                    foreach ($marcosDevidos as $marco) {
                        if ($contatoOp) {
                            [$c, $p] = $this->reservarPrivado($rotina, $designacao, $marco, $modelo, $execucao->correlacao, $atorRef, $jobs);
                            $criadas += $c;
                            $pendencias += $p;
                        }
                        if ($grupoId !== null) {
                            $criadas += $this->reservarGrupo($rotina, $designacao, $marco, $grupoId, $modelo, $execucao->correlacao, $atorRef, $jobs);
                        }
                    }
                }
                $rotina->proxima_execucao = CarbonImmutable::now()->utc()->addMinute();
                $rotina->save();
                $execucao->terminada_em = CarbonImmutable::now()->utc();
                $execucao->heartbeat_em = $execucao->terminada_em;
                $execucao->status = 'sucesso';
                $execucao->save();
                $this->auditoria->registrar([
                    'ator_tipo' => 'sistema', 'ator_referencia' => 'scheduler:'.$atorRef, 'correlacao_id' => (string) $execucao->correlacao,
                    'origem' => $atorRef, 'modulo' => 'comunicacao', 'acao' => 'lembrete.execucao', 'entidade' => 'execucoes_rotinas',
                    'entidade_id' => (string) $execucao->getKey(),
                    'depois' => ['execucao_id' => (int) $execucao->getKey(), 'criadas' => $criadas, 'pendencias' => $pendencias],
                ]);

                return ['execucao_id' => (int) $execucao->getKey(), 'criadas' => $criadas, 'pendencias' => $pendencias];
            });
        } catch (\Throwable $e) {
            $execucao->refresh();
            $execucao->terminada_em = CarbonImmutable::now()->utc();
            $execucao->heartbeat_em = $execucao->terminada_em;
            $execucao->status = 'falha';
            $execucao->erro_redigido = 'Execução falhou; efeitos parciais revertidos e pendências não enviadas.';
            $execucao->save();
            throw $e;
        }
        foreach ($jobs as $jobId) {
            Queue::push(new EnviarMensagemJob((int) $jobId));
        }

        return $resultado;
    }

    /** @param array{modelo_id: ?int, versao: int, conteudo: string} $modelo */
    /** @return array{0: int, 1: int} */
    private function reservarPrivado(RotinaProgramada $rotina, DesignacaoServico $designacao, string $marco, array $modelo, string $correlacaoExec, string $atorRef, array &$jobs): array
    {
        $chave = 'lembrete:'.$designacao->getKey().':'.$marco.':privado';
        if (MensagemSaida::query()->where('chave_idempotencia', $chave)->exists()) {
            return [0, 0];
        }
        $agora = CarbonImmutable::now()->utc();
        $pessoa = $designacao->pessoa instanceof Pessoa ? $designacao->pessoa : null;
        $telefone = $pessoa instanceof Pessoa ? trim((string) ($pessoa->getAttribute('telefone_cipher') ?? '')) : '';
        $consentiu = $pessoa instanceof Pessoa && $this->consentimentoVigente($pessoa);
        $mensagem = new MensagemSaida;
        $mensagem->grupo_id = null;
        $mensagem->destinatario_cipher = ($consentiu && preg_match('/^\+?\d{10,15}$/', $telefone) === 1) ? $telefone : null;
        $mensagem->modelo_id = $modelo['modelo_id'];
        $mensagem->modelo_chave = (string) $rotina->modelo_chave;
        $mensagem->modelo_versao = $modelo['versao'];
        $mensagem->dono_modulo = 'comunicacao';
        $mensagem->origem = 'rotina';
        $mensagem->correlacao = $correlacaoExec;
        $mensagem->status = $mensagem->destinatario_cipher !== null ? 'pendente' : 'suspenso';
        $mensagem->chave_idempotencia = $chave;
        $mensagem->tentativas = 0;
        $mensagem->agendada_em = $agora;
        $mensagem->atualizado_em = $agora;
        $mensagem->rotina_id = $rotina->getKey();
        $mensagem->origem_versao = (int) $rotina->versao;
        $mensagem->setAttribute('contexto_cifrado', ['designacao_id' => (int) $designacao->getKey(), 'marco' => $marco]);
        $mensagem->erro_redigido = $mensagem->destinatario_cipher !== null ? null : 'Contato operacional ausente ou consentimento próprio não confirmado; pendência explícita.';
        $mensagem->save();
        $acao = $mensagem->status === 'pendente' ? 'lembrete.programado' : 'lembrete.pendencia_contato';
        $this->auditoria->registrar([
            'ator_tipo' => 'sistema', 'ator_referencia' => 'scheduler:'.$atorRef, 'correlacao_id' => $correlacaoExec,
            'origem' => $atorRef, 'modulo' => 'comunicacao', 'acao' => $acao, 'entidade' => 'mensagens_saida',
            'entidade_id' => (string) $mensagem->getKey(),
            'depois' => ['mensagem_id' => (int) $mensagem->getKey(), 'designacao_id' => (int) $designacao->getKey(), 'marco' => $marco, 'destino' => 'privado', 'status' => $mensagem->status],
        ]);
        if ($mensagem->status === 'pendente') {
            $jobs[] = (int) $mensagem->getKey();

            return [1, 0];
        }

        return [0, 1];
    }

    /** @param array{modelo_id: ?int, versao: int, conteudo: string} $modelo */
    private function reservarGrupo(RotinaProgramada $rotina, DesignacaoServico $designacao, string $marco, int $grupoId, array $modelo, string $correlacaoExec, string $atorRef, array &$jobs): int
    {
        $grupo = GrupoMensagem::query()->find($grupoId);
        if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo) {
            return 0;
        }
        $chave = 'lembrete:'.$designacao->getKey().':'.$marco.':grupo:'.$grupoId;
        if (MensagemSaida::query()->where('chave_idempotencia', $chave)->exists()) {
            return 0;
        }
        $agora = CarbonImmutable::now()->utc();
        $mensagem = new MensagemSaida;
        $mensagem->grupo_id = $grupo->getKey();
        $mensagem->modelo_id = $modelo['modelo_id'];
        $mensagem->modelo_chave = (string) $rotina->modelo_chave;
        $mensagem->modelo_versao = $modelo['versao'];
        $mensagem->dono_modulo = 'comunicacao';
        $mensagem->origem = 'rotina';
        $mensagem->correlacao = $correlacaoExec;
        $mensagem->status = 'pendente';
        $mensagem->chave_idempotencia = $chave;
        $mensagem->tentativas = 0;
        $mensagem->agendada_em = $agora;
        $mensagem->atualizado_em = $agora;
        $mensagem->rotina_id = $rotina->getKey();
        $mensagem->origem_versao = (int) $rotina->versao;
        $mensagem->setAttribute('contexto_cifrado', ['designacao_id' => (int) $designacao->getKey(), 'marco' => $marco]);
        $mensagem->save();
        $this->auditoria->registrar([
            'ator_tipo' => 'sistema', 'ator_referencia' => 'scheduler:'.$atorRef, 'correlacao_id' => $correlacaoExec,
            'origem' => $atorRef, 'modulo' => 'comunicacao', 'acao' => 'lembrete.programado', 'entidade' => 'mensagens_saida',
            'entidade_id' => (string) $mensagem->getKey(),
            'depois' => ['mensagem_id' => (int) $mensagem->getKey(), 'designacao_id' => (int) $designacao->getKey(), 'marco' => $marco, 'destino' => 'grupo', 'status' => 'pendente'],
        ]);
        $jobs[] = (int) $mensagem->getKey();

        return 1;
    }

    /** @return array<string, mixed> */
    public function estadoSanitizado(): array
    {
        $rotina = $this->rotina();
        $ultima = ExecucaoRotina::query()->where('rotina_chave', self::CHAVE_ROTINA)->orderByDesc('id')->first();
        $mensagens = MensagemSaida::query()->where('origem', 'rotina')->whereNotNull('rotina_id')->orderByDesc('id')->limit(50)->get()->map(function (MensagemSaida $m): array {
            $ctx = $m->getAttribute('contexto_cifrado');
            $marco = is_array($ctx) ? (string) ($ctx['marco'] ?? '—') : '—';

            return [
                'id' => (int) $m->getKey(),
                'marco' => $marco,
                'destino' => $m->grupo_id !== null ? 'grupo autorizado' : 'privado autorizado',
                'status' => (string) $m->status,
                'tentativas' => (int) $m->tentativas,
                'erro_redigido' => $m->erro_redigido,
                'correlacao' => (string) $m->correlacao,
                'atualizado_em' => is_string($m->getAttribute('atualizado_em')) ? CarbonImmutable::parse((string) $m->getAttribute('atualizado_em'))->utc()->toIso8601String() : null,
            ];
        })->all();
        $agenda = $rotina instanceof RotinaProgramada ? $rotina->getAttribute('agenda') : null;

        return [
            'configurada' => $rotina instanceof RotinaProgramada,
            'ativa' => $rotina instanceof RotinaProgramada && $rotina->ativo,
            'versao' => $rotina instanceof RotinaProgramada ? (int) $rotina->versao : 0,
            'agenda' => is_array($agenda) ? [
                'marcos' => $agenda['marcos'] ?? [],
                'grupo_id' => $agenda['grupo_id'] ?? null,
                'contato_operacional' => (bool) ($agenda['contato_operacional'] ?? false),
                'contato_autorizado' => (bool) ($agenda['contato_autorizado'] ?? false),
                'modelo_chave' => (string) ($agenda['modelo_chave'] ?? ''),
            ] : null,
            'ultima_execucao' => $ultima instanceof ExecucaoRotina ? [
                'id' => (int) $ultima->getKey(), 'status' => (string) $ultima->status, 'iniciada_em' => $ultima->getAttribute('iniciada_em'),
                'terminada_em' => $ultima->getAttribute('terminada_em'), 'erro_redigido' => $ultima->erro_redigido,
            ] : null,
            'proxima_execucao' => $rotina instanceof RotinaProgramada && $rotina->proxima_execucao !== null ? (string) $rotina->getAttribute('proxima_execucao') : null,
            'mensagens' => $mensagens,
            'grupos' => $this->mensagens->gruposSanitizados(),
        ];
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
