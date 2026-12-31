<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Custodia;
use App\Models\Pessoa;
use App\Models\SessaoElevada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ciclo de elevação pessoal excepcional (root) vinculado exclusivamente à sessão/usuário (D7).
 * Não cria login root, papel permanente nem altera a matriz ordinária.
 */
class ElevarSessao
{
    public function __construct(
        private readonly RegistrarAuditoria $auditoria,
        private readonly VerificarFatores $fatores,
    ) {}

    /** @return array{ttl: int, inatividade: int, politica: string} */
    public function exigirD7Elevacao(): array
    {
        if (! (bool) config('identidade.custodia_habilitada', false)) {
            throw new CustodiaIndisponivelException('D7 pendente: contingência/elevação excepcional indisponível até homologação.');
        }
        $politica = trim((string) config('identidade.custodia_politica_versao', ''));
        if ($politica === '') {
            throw new CustodiaIndisponivelException('Política D7 (versão) não homologada; elevação indisponível.');
        }
        $ttl = (int) config('identidade.custodia_ttl_horas', 0);
        $inatividade = (int) config('identidade.elevacao_inatividade_minutos', 0);
        if ($ttl <= 0 || $inatividade <= 0) {
            throw new CustodiaIndisponivelException('TTL e inatividade não homologados (D7); elevação indisponível.');
        }
        if (trim((string) config('identidade.elevacao_segredo_institucional_hash', '')) === '') {
            throw new CustodiaIndisponivelException('Segredo institucional de elevação não homologado (D7).');
        }

        return ['ttl' => $ttl, 'inatividade' => $inatividade, 'politica' => $politica];
    }

    public function elegivel(Usuario $u): bool
    {
        $elegiveis = config('identidade.custodia_elegiveis', []);

        return $u->ativo && $u->pessoa?->ativo && is_array($elegiveis)
            && (in_array((string) $u->getAttribute('email'), $elegiveis, true) || in_array((string) $u->getKey(), $elegiveis, true));
    }

    public function elevar(Usuario $ator, string $novaSessaoId, string $segredoInstitucional, string $fatorMfa, string $justificativa, bool $confirmouIdentidade): SessaoElevada
    {
        $d7 = $this->exigirD7Elevacao();
        if (! $this->elegivel($ator)) {
            throw new AuthorizationException('Operador não elegível para contingência (D7).');
        }
        if (! $confirmouIdentidade) {
            throw new \InvalidArgumentException('Confirme a identidade individual e as consequências da elevação.');
        }
        $justificativa = trim($justificativa);
        if ($justificativa === '') {
            throw new \InvalidArgumentException('Informe a justificativa da elevação.');
        }
        if (trim($segredoInstitucional) === '') {
            throw new \InvalidArgumentException('Informe o segredo institucional protegido (segunda autenticação).');
        }
        if (trim($fatorMfa) === '') {
            throw new \InvalidArgumentException('Informe o fator MFA pessoal homologado.');
        }
        if (trim($novaSessaoId) === '') {
            throw new \InvalidArgumentException('Sessão inválida para elevação.');
        }

        $maxTentativas = max(1, (int) config('identidade.elevacao_max_tentativas', 5));
        $chaveTentativas = 'elevacao:tentativas:'.$ator->getKey();
        if ((int) Cache::get($chaveTentativas, 0) >= $maxTentativas) {
            throw new \InvalidArgumentException('Limite de tentativas de elevação atingido; aguarde e tente novamente.');
        }

        $segredoEsperado = trim((string) config('identidade.elevacao_segredo_institucional_hash', ''));
        if (! hash_equals($segredoEsperado, $this->fatores->hash($segredoInstitucional))) {
            Cache::increment($chaveTentativas);
            $this->registrarNegativa($ator, 'segredo_invalido');

            throw new \InvalidArgumentException('Segredo institucional inválido; elevação negada.');
        }

        try {
            $elevacao = DB::transaction(function () use ($ator, $novaSessaoId, $fatorMfa, $justificativa, $d7): SessaoElevada {
                $atual = Usuario::query()->lockForUpdate()->find($ator->getKey());
                $pessoa = $atual instanceof Usuario ? Pessoa::query()->lockForUpdate()->find($atual->pessoa_id) : null;
                if (! $atual instanceof Usuario || ! $pessoa instanceof Pessoa || ! $atual->ativo || ! $pessoa->ativo || ! $this->elegivel($atual)) {
                    throw new AuthorizationException('Operador não elegível ou inativo no momento da elevação.');
                }
                $instalacao = EstadoInstalacao::atual()->identificacao();
                $custodia = Custodia::query()
                    ->where('instalacao_id', $instalacao)
                    ->where('usuario_id', $atual->getKey())
                    ->where('estado', 'ativa')
                    ->lockForUpdate()
                    ->first();
                if (! $custodia instanceof Custodia) {
                    throw new \InvalidArgumentException('Custódia ativa ausente para esta instalação; prepare-a antes de elevar.');
                }
                if (! $this->fatores->verificar((string) $custodia->verificador, $fatorMfa)) {
                    throw new \InvalidArgumentException('Fator MFA pessoal inválido; elevação negada.');
                }

                $agora = CarbonImmutable::now()->utc();
                $elevacao = new SessaoElevada;
                $elevacao->usuario_id = $atual->getKey();
                $elevacao->sessao_id = hash('sha256', $novaSessaoId);
                $elevacao->verificado_em = $agora;
                $elevacao->mfa_metodo = $custodia->metodo_mfa;
                $elevacao->aberto_em = $agora;
                $elevacao->expira_em = $agora->addHours($d7['ttl']);
                $elevacao->ultima_atividade_em = $agora;
                $elevacao->limite_inatividade_minutos = $d7['inatividade'];
                $elevacao->justificativa = mb_substr($justificativa, 0, 500);
                $elevacao->politica_versao = mb_substr($d7['politica'], 0, 60);
                $elevacao->versao_custodia = (int) $custodia->versao;
                $elevacao->versao_autenticacao = (int) $atual->versao_autenticacao;
                $elevacao->revisao = 1;
                $elevacao->save();

                $this->auditoria->registrar([
                    'usuario_id' => $atual->getKey(),
                    'ator_tipo' => 'usuario',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web',
                    'modulo' => 'contingencia',
                    'acao' => 'elevacao.aberta',
                    'justificativa' => mb_substr($justificativa, 0, 200),
                    'entidade' => 'sessoes_elevadas',
                    'entidade_id' => (string) $elevacao->getKey(),
                    'sessao_elevada_id' => $elevacao->getKey(),
                    'depois' => $this->redigir($elevacao),
                ]);

                return $elevacao->refresh();
            });
        } catch (\InvalidArgumentException $e) {
            Cache::increment($chaveTentativas);
            $this->registrarNegativa($ator, str_contains(mb_strtolower($e->getMessage()), 'mfa') ? 'mfa_invalido' : 'elevacao_recusada');
            throw $e;
        }

        Cache::forget($chaveTentativas);

        return $elevacao;
    }

    /** Contexto elevado da sessão atual: revalida em cada operação (relógio servidor) e encerra pendências de forma preguiçosa. */
    public function contextoElevado(?Usuario $usuario, ?string $sessaoId): ?SessaoElevada
    {
        if (! $usuario instanceof Usuario || $sessaoId === null || $sessaoId === '') {
            return null;
        }
        $registro = SessaoElevada::query()
            ->where('usuario_id', $usuario->getKey())
            ->where('sessao_id', hash('sha256', $sessaoId))
            ->whereNull('encerrado_em')
            ->first();
        if (! $registro instanceof SessaoElevada) {
            return null;
        }
        try {
            $d7 = $this->exigirD7Elevacao();
        } catch (CustodiaIndisponivelException) {
            $this->encerrarRegistro($registro, 'revogacao', null);

            return null;
        }
        if ($d7['politica'] !== (string) $registro->politica_versao) {
            $this->encerrarRegistro($registro, 'revogacao', null);

            return null;
        }
        try {
            $instalacaoAtual = EstadoInstalacao::atual()->identificacao();
        } catch (\Throwable) {
            $this->encerrarRegistro($registro, 'revogacao', null);

            return null;
        }
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            $this->encerrarRegistro($registro, 'inativacao', null);

            return null;
        }
        if ((int) $usuario->versao_autenticacao !== (int) $registro->versao_autenticacao) {
            $this->encerrarRegistro($registro, 'reset', null);

            return null;
        }
        $custodia = Custodia::query()->where('usuario_id', $usuario->getKey())->where('estado', 'ativa')->first();
        if (! $custodia instanceof Custodia || (int) $custodia->versao !== (int) $registro->versao_custodia || $custodia->instalacao_id !== $instalacaoAtual) {
            $this->encerrarRegistro($registro, 'revogacao', null);

            return null;
        }
        $agora = CarbonImmutable::now()->utc();
        $expira = $this->comoUtc($registro->expira_em);
        $atividade = $this->comoUtc($registro->ultima_atividade_em);
        if ($expira === null || $agora >= $expira) {
            $this->encerrarRegistro($registro, 'ttl', null);

            return null;
        }
        if ($atividade === null || $agora >= $atividade->addMinutes((int) $registro->limite_inatividade_minutos)) {
            $this->encerrarRegistro($registro, 'inatividade', null);

            return null;
        }

        // Atividade conta em janela mínima (60 s): polling/requisições automáticas não renovam inatividade indefinidamente.
        if (($agora->getTimestamp() - $atividade->getTimestamp()) >= 60) {
            $registro->ultima_atividade_em = $agora;
            $registro->save();
        }

        return $registro->refresh();
    }

    public function sair(Usuario $ator, string $sessaoId): void
    {
        $registro = SessaoElevada::query()
            ->where('usuario_id', $ator->getKey())
            ->where('sessao_id', hash('sha256', $sessaoId))
            ->whereNull('encerrado_em')
            ->first();
        if ($registro instanceof SessaoElevada) {
            $this->encerrarRegistro($registro, 'saida', $ator);
        }
    }

    public function revogar(int $elevacaoId, Usuario $ator, string $motivo): SessaoElevada
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Informe o motivo da revogação.');
        }

        return DB::transaction(function () use ($elevacaoId, $ator, $motivo): SessaoElevada {
            $registro = SessaoElevada::query()->lockForUpdate()->find($elevacaoId);
            if (! $registro instanceof SessaoElevada) {
                throw new \InvalidArgumentException('Elevação inexistente.');
            }
            if ($registro->encerrado_em !== null) {
                throw new \InvalidArgumentException('Elevação já encerrada.');
            }
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'contingencia',
                'acao' => 'elevacao.revogacao_solicitada',
                'justificativa' => mb_substr($motivo, 0, 200),
                'entidade' => 'sessoes_elevadas',
                'entidade_id' => (string) $registro->getKey(),
                'sessao_elevada_id' => $registro->getKey(),
            ]);

            return $this->encerrarRegistro($registro, 'revogacao', $ator, $motivo);
        });
    }

    public function encerrarPorSessao(string $sessaoId, string $motivo): void
    {
        $registros = SessaoElevada::query()->where('sessao_id', hash('sha256', $sessaoId))->whereNull('encerrado_em')->get();
        foreach ($registros as $registro) {
            $this->encerrarRegistro($registro, $motivo, null);
        }
    }

    private function encerrarRegistro(SessaoElevada $registro, string $motivo, ?Usuario $ator, ?string $detalhe = null): SessaoElevada
    {
        $antes = $this->redigir($registro);
        $registro->encerrado_em = CarbonImmutable::now()->utc();
        $registro->encerrado_motivo = $motivo;
        $registro->revisao = (int) $registro->revisao + 1;
        $registro->save();

        $this->auditoria->registrar([
            'usuario_id' => $ator?->getKey(),
            'ator_tipo' => $ator instanceof Usuario ? 'usuario' : 'sistema',
            'correlacao_id' => (string) Str::uuid(),
            'origem' => $ator instanceof Usuario ? 'web' : 'sistema',
            'modulo' => 'contingencia',
            'acao' => 'elevacao.encerrada',
            'justificativa' => mb_substr($detalhe ?? ('motivo:'.$motivo), 0, 200),
            'entidade' => 'sessoes_elevadas',
            'entidade_id' => (string) $registro->getKey(),
            'sessao_elevada_id' => $registro->getKey(),
            'antes' => $antes,
            'depois' => $this->redigir($registro),
        ]);

        return $registro->refresh();
    }

    private function registrarNegativa(Usuario $ator, string $motivo): void
    {
        try {
            $this->auditoria->registrar([
                'usuario_id' => $ator->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'web',
                'modulo' => 'contingencia',
                'acao' => 'elevacao.negada',
                'justificativa' => mb_substr($motivo, 0, 60),
                'entidade' => 'sessoes_elevadas',
            ]);
        } catch (\Throwable) {
            // Negativa não depende da trilha.
        }
    }

    /** @return array<string, mixed> */
    private function redigir(SessaoElevada $elevacao): array
    {
        return [
            'usuario_id' => $elevacao->usuario_id,
            'aberto_em' => $this->comoUtc($elevacao->aberto_em)?->toIso8601String(),
            'expira_em' => $this->comoUtc($elevacao->expira_em)?->toIso8601String(),
            'ultima_atividade_em' => $this->comoUtc($elevacao->ultima_atividade_em)?->toIso8601String(),
            'limite_inatividade_minutos' => (int) $elevacao->limite_inatividade_minutos,
            'politica_versao' => $elevacao->politica_versao,
            'versao_custodia' => (int) $elevacao->versao_custodia,
            'mfa_metodo' => $elevacao->mfa_metodo,
            'justificativa' => $elevacao->justificativa,
            'encerrado_em' => $this->comoUtc($elevacao->encerrado_em)?->toIso8601String(),
            'encerrado_motivo' => $elevacao->encerrado_motivo,
            'revisao' => (int) $elevacao->revisao,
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
}
