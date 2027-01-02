<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

class InvalidarAutenticacao
{
    /** Invalida sessões/cookies das contas da pessoa e incrementa a versão de autenticação sob lock. */
    public function invalidarDaPessoa(int $pessoaId): void
    {
        $usuarios = Usuario::query()->where('pessoa_id', $pessoaId)->lockForUpdate()->get();
        foreach ($usuarios as $usuario) {
            Usuario::query()->whereKey($usuario->getKey())->update([
                'versao_autenticacao' => (int) $usuario->versao_autenticacao + 1,
                'remember_token' => null,
            ]);
        }
        $emails = $usuarios->pluck('email')
            ->map(fn (mixed $email): string => mb_strtolower(trim((string) $email)))
            ->filter(fn (string $email): bool => $email !== '')
            ->unique()
            ->values()
            ->all();
        if ($emails !== []) {
            // Revoga links de recuperação emitidos antes da desativação/inativação na mesma transação.
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
        }
    }

    public function versaoAtual(int $usuarioId): ?int
    {
        $versao = Usuario::query()->whereKey($usuarioId)->value('versao_autenticacao');

        return $versao === null ? null : (int) $versao;
    }
}
