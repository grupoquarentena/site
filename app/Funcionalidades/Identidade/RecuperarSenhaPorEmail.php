<?php

namespace App\Funcionalidades\Identidade;

use App\Funcionalidades\Comunicacao\EnviarEmail;
use App\Mail\RecuperacaoSenhaMail;
use App\Models\Pessoa;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class RecuperarSenhaPorEmail
{
    public function __construct(
        private readonly EnviarEmail $email,
        private readonly InvalidarAutenticacao $invalidacao,
        private readonly RegistrarAuditoria $auditoria,
    ) {}

    /** Envia link de uso único; resposta pública não revela existência da conta. */
    public function solicitar(string $email): void
    {
        if (! config('identidade.recuperacao_email_habilitada', true)) {
            return;
        }
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            return;
        }

        $chaveLimite = 'recuperacao-senha:'.hash('sha256', $email);
        $max = max(1, (int) config('identidade.recuperacao_max_solicitacoes', 3));
        $janela = max(1, (int) config('identidade.recuperacao_janela_minutos', 60)) * 60;
        if (RateLimiter::tooManyAttempts($chaveLimite, $max)) {
            return;
        }
        RateLimiter::hit($chaveLimite, $janela);

        $usuario = Usuario::query()
            ->whereRaw('lower(email) = ?', [$email])
            ->where('ativo', true)
            ->where('pendente_ativacao', false)
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->with('pessoa')
            ->first();
        if (! $usuario instanceof Usuario || ! $usuario->pessoa instanceof Pessoa) {
            return;
        }

        $ttl = max(1, (int) config('identidade.recuperacao_ttl_minutos', 60));
        $token = Str::random(64);
        $hash = hash('sha256', $token);
        $agora = CarbonImmutable::now('UTC');
        $link = route('recuperar-senha.redefinir', ['token' => $token, 'email' => $email]);

        try {
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => $hash,
                    'created_at' => $agora,
                    'expira_em' => $agora->addMinutes($ttl),
                    'tentativas' => 0,
                    'usado_em' => null,
                ]
            );
            $this->email->enviar(
                $email,
                new RecuperacaoSenhaMail((string) $usuario->pessoa->nome_exibicao, $link, $ttl),
            );
        } catch (\Throwable $e) {
            DB::table('password_reset_tokens')->where('email', $email)->where('token', $hash)->delete();
            try {
                $this->auditoria->registrar([
                    'ator_tipo' => 'sistema',
                    'correlacao_id' => (string) Str::uuid(),
                    'origem' => 'web',
                    'modulo' => 'identidade',
                    'acao' => 'recuperacao.email.falhou',
                    'entidade' => 'usuarios',
                    'entidade_id' => (string) $usuario->getKey(),
                    'depois' => ['erro' => $e::class],
                ]);
            } catch (\Throwable) {
                // A resposta pública permanece genérica mesmo se a trilha falhar.
            }
        }
    }

    public function redefinir(string $email, string $token, string $novaSenha, string $confirmacao): Usuario
    {
        if (! config('identidade.recuperacao_email_habilitada', true)) {
            throw new ContaIndisponivelException('Recuperação por e-mail desabilitada por configuração operacional (D7).');
        }
        $email = mb_strtolower(trim($email));
        $token = trim($token);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254 || $token === '') {
            throw new \InvalidArgumentException('Link de recuperação inválido ou expirado. Solicite uma nova recuperação.');
        }
        if (mb_strlen($novaSenha) < 12) {
            throw new \InvalidArgumentException('A nova senha deve ter no mínimo 12 caracteres.');
        }
        if (strlen($novaSenha) > 72) {
            throw new \InvalidArgumentException('A nova senha deve ter no máximo 72 bytes UTF-8.');
        }
        if ($novaSenha !== $confirmacao) {
            throw new \InvalidArgumentException('A confirmação da nova senha não confere.');
        }

        $maxTentativas = max(1, (int) config('identidade.recuperacao_max_tentativas', 5));
        $resultado = DB::transaction(function () use ($email, $token, $novaSenha, $maxTentativas): array {
            // Ordem única de bloqueio (usuário → token) para evitar deadlock com InvalidarAutenticacao.
            $usuario = Usuario::query()
                ->whereRaw('lower(email) = ?', [$email])
                ->where('ativo', true)
                ->where('pendente_ativacao', false)
                ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
                ->lockForUpdate()
                ->first();
            $registro = DB::table('password_reset_tokens')->where('email', $email)->lockForUpdate()->first();
            $agora = CarbonImmutable::now('UTC');
            $expirado = ! $registro instanceof \stdClass
                || $registro->usado_em !== null
                || $registro->expira_em === null
                || CarbonImmutable::parse((string) $registro->expira_em, 'UTC')->lte($agora)
                || (int) $registro->tentativas >= $maxTentativas;
            if ($expirado) {
                return ['erro' => 'Link de recuperação inválido ou expirado. Solicite uma nova recuperação.'];
            }
            if (! hash_equals((string) $registro->token, hash('sha256', $token))) {
                DB::table('password_reset_tokens')->where('email', $email)->increment('tentativas');

                return ['erro' => 'Link de recuperação inválido ou expirado. Solicite uma nova recuperação.'];
            }
            if (! $usuario instanceof Usuario) {
                return ['erro' => 'Conta indisponível para recuperação por e-mail.'];
            }
            if (Hash::check($novaSenha, (string) $usuario->getAttribute('password'))) {
                return ['erro' => 'A nova senha deve ser diferente da senha atual.'];
            }
            $antes = ['revisao' => (int) $usuario->revisao, 'versao_autenticacao' => (int) $usuario->versao_autenticacao];
            $usuario->forceFill(['password' => $novaSenha, 'revisao' => (int) $usuario->revisao + 1])->save();
            $this->invalidacao->invalidarDaPessoa($usuario->pessoa_id);
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            $this->auditoria->registrar([
                'usuario_id' => $usuario->getKey(),
                'ator_tipo' => 'usuario',
                'correlacao_id' => (string) Str::uuid(),
                'origem' => 'email',
                'modulo' => 'identidade',
                'acao' => 'senha.redefinida_email',
                'entidade' => 'usuarios',
                'entidade_id' => (string) $usuario->getKey(),
                'antes' => $antes,
                'depois' => ['revisao' => (int) $usuario->revisao, 'sessoes_invalidadas' => true],
            ]);

            return ['usuario' => $usuario->refresh()];
        });

        if (isset($resultado['erro'])) {
            throw new \InvalidArgumentException((string) $resultado['erro']);
        }

        return $resultado['usuario'];
    }
}
