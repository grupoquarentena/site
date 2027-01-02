<?php

namespace App\Funcionalidades\Identidade;

use App\Models\SessaoElevada;
use App\Models\Usuario;

/** Contexto da requisição atual: elevação excepcional válida resolvida pelo middleware (nunca em cache comum). */
class ContextoElevacao
{
    private ?SessaoElevada $atual = null;

    public function definir(?SessaoElevada $elevacao): void
    {
        $this->atual = $elevacao;
    }

    public function limpar(): void
    {
        $this->atual = null;
    }

    public function atual(): ?SessaoElevada
    {
        return $this->atual;
    }

    public function ativaParaPessoa(int $pessoaId): bool
    {
        $elevacao = $this->atual;
        if (! $elevacao instanceof SessaoElevada) {
            return false;
        }
        $usuario = $elevacao->usuario;
        if (! $usuario instanceof Usuario) {
            $usuario = Usuario::query()->find($elevacao->usuario_id);
        }

        return $usuario instanceof Usuario && (int) $usuario->pessoa_id === $pessoaId;
    }
}
