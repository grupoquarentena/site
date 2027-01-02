<?php

namespace App\Funcionalidades\Comunicacao;

use App\Funcionalidades\Identidade\Capacidades;
use App\Funcionalidades\Identidade\ConflitoRevisaoException;
use App\Funcionalidades\Identidade\RegistrarAuditoria;
use App\Jobs\EnviarMensagem as EnviarMensagemJob;
use App\Models\ExecucaoRotina;
use App\Models\GrupoMensagem;
use App\Models\MensagemSaida;
use App\Models\OcorrenciaReuniao;
use App\Models\Pessoa;
use App\Models\RotinaProgramada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/** Divulgação de cada ocorrência da agenda no horário configurado (Story 4.5). */
class ProgramarDivulgacao
{
    public const CHAVE_ROTINA = 'divulgacoes_reuniao';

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

    public function configurarAntecedencia(int $minutos, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        if ($minutos < 1 || $minutos > 1440) {
            throw new \InvalidArgumentException('Antecedência deve ficar entre 1 e 1440 minutos.');
        }

        return $this->mutar($versaoEsperada, $ator, 'gestao_agenda', 'divulgacao.antecedencia_configurada', function (RotinaProgramada $r) use ($minutos): array {
            $agenda = $this->agenda($r);
            $agenda['antecedencia_minutos'] = $minutos;

            return $agenda;
        });
    }

    public function configurarDestino(int $grupoId, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        $grupo = GrupoMensagem::query()->find($grupoId);
        if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo || (string) $grupo->finalidade !== 'servico') {
            throw new \InvalidArgumentException('Divulgação exige grupo autorizado com finalidade serviço.');
        }

        return $this->mutar($versaoEsperada, $ator, 'gestao_comunicacao', 'divulgacao.destino_configurado', function (RotinaProgramada $r) use ($grupo): array {
            $agenda = $this->agenda($r);
            $agenda['grupo_id'] = (int) $grupo->getKey();
            $r->setAttribute('destino_ref_cipher', (string) $grupo->getAttribute('identificador_cipher'));

            return $agenda;
        });
    }

    public function configurarModelo(string $modeloChave, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        if (preg_match('/^[a-z0-9_]{3,80}$/', $modeloChave) !== 1) {
            throw new \InvalidArgumentException('Chave de modelo inválida.');
        }
        try {
            $modelo = $this->versionar->conteudoParaNovoEnvio($modeloChave);
        } catch (MensagemIndisponivelException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        if ($modelo['modelo_id'] === null) {
            throw new \InvalidArgumentException('Divulgação exige modelo próprio aprovado no catálogo.');
        }

        return $this->mutar($versaoEsperada, $ator, 'gestao_comunicacao', 'divulgacao.modelo_configurado', function (RotinaProgramada $r) use ($modeloChave): array {
            $agenda = $this->agenda($r);
            $agenda['modelo_chave'] = $modeloChave;
            $r->modelo_chave = $modeloChave;

            return $agenda;
        });
    }

    public function habilitar(bool $habilitada, int $versaoEsperada, Usuario $ator): RotinaProgramada
    {
        return $this->mutar($versaoEsperada, $ator, 'gestao_agenda', $habilitada ? 'divulgacao.habilitada' : 'divulgacao.desabilitada', function (RotinaProgramada $r) use ($habilitada): array {
            $agenda = $this->agenda($r);
            if ($habilitada && (empty($agenda['grupo_id']) || empty($agenda['modelo_chave']))) {
                throw new \InvalidArgumentException('Configure grupo e modelo antes de habilitar a divulgação.');
            }
            if ($habilitada && ! $this->mensagens->habilitada()) {
                throw new \InvalidArgumentException('Gate operacional de envio desligado; habilitação da divulgação bloqueada até homologação.');
            }
            $r->ativo = $habilitada;
            $r->proxima_execucao = $habilitada ? CarbonImmutable::now()->utc() : null;

            return $agenda;
        }, true);
    }

    /** @return array{execucao_id: int, criadas: int} */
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
            $resultado = DB::transaction(function () use ($atorRef, $agora, $execucao, &$jobs): array {
                if (DB::getDriverName() === 'pgsql') {
                    DB::select('select pg_advisory_xact_lock(hashtext(?)::bigint)', ['quarentena:divulgacoes:execucao']);
                }
                $rotina = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->lockForUpdate()->first();
                if (! $rotina instanceof RotinaProgramada || ! $rotina->ativo) {
                    $execucao->terminada_em = CarbonImmutable::now()->utc();
                    $execucao->heartbeat_em = $execucao->terminada_em;
                    $execucao->status = 'sucesso';
                    $execucao->erro_redigido = 'Rotina ausente ou desabilitada; nenhuma divulgação programada.';
                    $execucao->save();

                    return ['execucao_id' => (int) $execucao->getKey(), 'criadas' => 0];
                }
                $agenda = $this->agenda($rotina);
                $minutos = (int) ($agenda['antecedencia_minutos'] ?? 15);
                $grupoId = (int) ($agenda['grupo_id'] ?? 0);
                $modeloChave = (string) ($agenda['modelo_chave'] ?? '');
                $grupo = GrupoMensagem::query()->find($grupoId);
                if (! $grupo instanceof GrupoMensagem || ! $grupo->ativo || (string) $grupo->finalidade !== 'servico') {
                    throw new \InvalidArgumentException('Destino de divulgação inválido ou inativo.');
                }
                if ($modeloChave === '') {
                    throw new \InvalidArgumentException('Divulgação sem modelo configurado.');
                }
                $modelo = $this->versionar->conteudoParaNovoEnvio($modeloChave);
                if ($modelo['modelo_id'] === null) {
                    throw new \InvalidArgumentException('Divulgação exige modelo próprio aprovado.');
                }
                $inicioJanela = $agora->startOfMinute()->addMinutes($minutos);
                $fimJanela = $inicioJanela->addMinute();
                $ocorrencias = OcorrenciaReuniao::query()
                    ->where('estado', 'ativa')
                    ->where('inicio_utc', '>=', $inicioJanela)
                    ->where('inicio_utc', '<', $fimJanela)
                    ->orderBy('inicio_utc')->get();
                $criadas = 0;
                foreach ($ocorrencias as $ocorrencia) {
                    $chave = 'divulgacao:'.$ocorrencia->getKey().':v'.$ocorrencia->versao.':grupo:'.$grupo->getKey();
                    if (MensagemSaida::query()->where('chave_idempotencia', $chave)->exists()) {
                        continue;
                    }
                    $msg = new MensagemSaida;
                    $msg->grupo_id = $grupo->getKey();
                    $msg->modelo_id = $modelo['modelo_id'];
                    $msg->modelo_chave = $modeloChave;
                    $msg->modelo_versao = $modelo['versao'];
                    $msg->dono_modulo = 'comunicacao';
                    $msg->origem = 'rotina';
                    $msg->correlacao = $execucao->correlacao;
                    $msg->status = 'pendente';
                    $msg->chave_idempotencia = $chave;
                    $msg->tentativas = 0;
                    $msg->agendada_em = $agora;
                    $msg->atualizado_em = $agora;
                    $msg->rotina_id = $rotina->getKey();
                    $msg->origem_versao = (int) $rotina->versao;
                    $msg->setAttribute('contexto_cifrado', [
                        'ocorrencia_id' => (int) $ocorrencia->getKey(),
                        'ocorrencia_versao' => (int) $ocorrencia->versao,
                        'inicio_utc' => $this->comoUtc($ocorrencia->getAttribute('inicio_utc'))?->toIso8601String(),
                        'antecedencia_minutos' => $minutos,
                        'tolerancia_atraso_minutos' => max(1, (int) config('comunicacao.divulgacoes.tolerancia_atraso_minutos', 1)),
                    ]);
                    $msg->save();
                    $this->auditoria->registrar([
                        'ator_tipo' => 'sistema', 'ator_referencia' => 'scheduler:'.$atorRef, 'correlacao_id' => (string) $execucao->correlacao,
                        'origem' => $atorRef, 'modulo' => 'comunicacao', 'acao' => 'divulgacao.programada', 'entidade' => 'mensagens_saida',
                        'entidade_id' => (string) $msg->getKey(),
                        'depois' => ['mensagem_id' => (int) $msg->getKey(), 'ocorrencia_id' => (int) $ocorrencia->getKey(), 'ocorrencia_versao' => (int) $ocorrencia->versao, 'destino' => 'grupo', 'status' => 'pendente'],
                    ]);
                    $jobs[] = (int) $msg->getKey();
                    $criadas++;
                }
                $rotina->proxima_execucao = CarbonImmutable::now()->utc()->addMinute();
                $rotina->save();
                $execucao->terminada_em = CarbonImmutable::now()->utc();
                $execucao->heartbeat_em = $execucao->terminada_em;
                $execucao->status = 'sucesso';
                $execucao->save();
                $this->auditoria->registrar([
                    'ator_tipo' => 'sistema', 'ator_referencia' => 'scheduler:'.$atorRef, 'correlacao_id' => (string) $execucao->correlacao,
                    'origem' => $atorRef, 'modulo' => 'comunicacao', 'acao' => 'divulgacao.execucao', 'entidade' => 'execucoes_rotinas',
                    'entidade_id' => (string) $execucao->getKey(),
                    'depois' => ['execucao_id' => (int) $execucao->getKey(), 'criadas' => $criadas],
                ]);

                return ['execucao_id' => (int) $execucao->getKey(), 'criadas' => $criadas];
            });
        } catch (\Throwable $e) {
            $execucao->refresh();
            $execucao->terminada_em = CarbonImmutable::now()->utc();
            $execucao->heartbeat_em = $execucao->terminada_em;
            $execucao->status = 'falha';
            $execucao->erro_redigido = 'Execução de divulgação falhou; efeitos parciais revertidos.';
            $execucao->save();
            throw $e;
        }
        foreach ($jobs as $jobId) {
            Queue::push(new EnviarMensagemJob((int) $jobId));
        }

        return $resultado;
    }

    /** @return array<string, mixed> */
    public function estadoSanitizado(): array
    {
        $rotina = $this->rotina();
        $agenda = $rotina instanceof RotinaProgramada ? $this->agenda($rotina) : [];
        $ultima = ExecucaoRotina::query()->where('rotina_chave', self::CHAVE_ROTINA)->orderByDesc('id')->first();
        $mensagens = MensagemSaida::query()->where('origem', 'rotina')->where('rotina_id', $rotina?->getKey())->orderByDesc('id')->limit(50)->get()->map(function (MensagemSaida $m): array {
            $ctx = $m->getAttribute('contexto_cifrado');

            return [
                'id' => (int) $m->getKey(),
                'ocorrencia_id' => is_array($ctx) ? (int) ($ctx['ocorrencia_id'] ?? 0) : 0,
                'ocorrencia_versao' => is_array($ctx) ? (int) ($ctx['ocorrencia_versao'] ?? 0) : 0,
                'status' => (string) $m->status,
                'tentativas' => (int) $m->tentativas,
                'erro_redigido' => $m->erro_redigido,
                'correlacao' => (string) $m->correlacao,
                'atualizado_em' => is_string($m->getAttribute('atualizado_em')) ? CarbonImmutable::parse((string) $m->getAttribute('atualizado_em'))->utc()->toIso8601String() : null,
            ];
        })->all();

        return [
            'configurada' => $rotina instanceof RotinaProgramada,
            'ativa' => $rotina instanceof RotinaProgramada && $rotina->ativo,
            'versao' => $rotina instanceof RotinaProgramada ? (int) $rotina->versao : 0,
            'antecedencia_minutos' => (int) ($agenda['antecedencia_minutos'] ?? 15),
            'grupo_id' => $agenda['grupo_id'] ?? null,
            'modelo_chave' => (string) ($agenda['modelo_chave'] ?? ''),
            'ultima_execucao' => $ultima instanceof ExecucaoRotina ? ['id' => (int) $ultima->getKey(), 'status' => (string) $ultima->status, 'terminada_em' => $ultima->getAttribute('terminada_em'), 'erro_redigido' => $ultima->erro_redigido] : null,
            'proxima_execucao' => $rotina instanceof RotinaProgramada && $rotina->proxima_execucao !== null ? (string) $rotina->getAttribute('proxima_execucao') : null,
            'mensagens' => $mensagens,
            'grupos' => GrupoMensagem::query()->where('ativo', true)->where('finalidade', 'servico')->orderBy('id')->limit(100)->get()->map(fn (GrupoMensagem $g): array => ['id' => (int) $g->getKey(), 'nome' => (string) $g->nome])->all(),
        ];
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

    /** @return array<string, mixed> */
    private function agenda(RotinaProgramada $rotina): array
    {
        $a = $rotina->getAttribute('agenda');

        return is_array($a) ? $a : [];
    }

    /** @param callable(RotinaProgramada): array<string, mixed> $mutacao */
    private function mutar(int $versaoEsperada, Usuario $ator, string $capacidade, string $acao, callable $mutacao, bool $exigeAmbas = false): RotinaProgramada
    {
        return DB::transaction(function () use ($versaoEsperada, $ator, $capacidade, $acao, $mutacao, $exigeAmbas): RotinaProgramada {
            $ator = $this->exigirAutoridade($ator, $capacidade, $exigeAmbas);
            $rotina = RotinaProgramada::query()->where('chave', self::CHAVE_ROTINA)->lockForUpdate()->first();
            if (! $rotina instanceof RotinaProgramada) {
                if ($versaoEsperada !== 0) {
                    throw new ConflitoRevisaoException('Rotina inexistente para a revisão informada.');
                }
                $rotina = new RotinaProgramada;
                $rotina->chave = self::CHAVE_ROTINA;
                $rotina->nome = 'Divulgação de reuniões';
                $rotina->ativo = false;
                $rotina->dono_modulo = 'comunicacao';
                $rotina->versao = 0;
            } elseif ((int) $rotina->versao !== $versaoEsperada) {
                throw new ConflitoRevisaoException('Rotina alterada por outra sessão. Recarregue.');
            }
            $agenda = $mutacao($rotina);
            $rotina->setAttribute('agenda', $agenda);
            $rotina->versao = (int) $rotina->versao + 1;
            $rotina->save();
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(), 'ator_tipo' => 'usuario', 'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web', 'modulo' => 'comunicacao', 'acao' => $acao, 'entidade' => 'rotinas_programadas',
                'entidade_id' => (string) $rotina->getKey(),
                'depois' => ['rotina_id' => (int) $rotina->getKey(), 'versao' => (int) $rotina->versao, 'antecedencia_minutos' => $agenda['antecedencia_minutos'] ?? null, 'grupo_id' => $agenda['grupo_id'] ?? null, 'modelo_chave' => $agenda['modelo_chave'] ?? null, 'ativo' => (bool) $rotina->ativo],
            ]);

            return $rotina->refresh();
        });
    }

    private function exigirAutoridade(Usuario $ator, string $capacidade, bool $exigeAmbas): Usuario
    {
        $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
        $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
        $vigente = $atual instanceof Usuario && $pessoa instanceof Pessoa && $atual->ativo && $pessoa->ativo
            && $this->capacidades->travarEConfirmarVigencia((int) $atual->pessoa_id)
            && $this->capacidades->pode((int) $atual->pessoa_id, $capacidade, null, 'gestao_completa');
        if ($vigente && $exigeAmbas) {
            $vigente = $this->capacidades->pode((int) $atual->pessoa_id, 'gestao_comunicacao', null, 'gestao_completa');
        }
        if (! $vigente) {
            throw new AuthorizationException('Autoridade revogada no momento da operação.');
        }

        return $atual;
    }
}
