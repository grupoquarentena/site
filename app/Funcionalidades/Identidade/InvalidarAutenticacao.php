<?php

namespace App\Funcionalidades\Identidade;

use App\Models\Usuario;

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
    }

    public function versaoAtual(int $usuarioId): ?int
    {
        $versao = Usuario::query()->whereKey($usuarioId)->value('versao_autenticacao');

        return $versao === null ? null : (int) $versao;
    }
}
