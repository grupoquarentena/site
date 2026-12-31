<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\PermissaoUsuario;
use App\Models\Usuario;

class DelegacaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->gestorVigente($usuario);
    }

    public function create(Usuario $usuario): bool
    {
        return $this->gestorVigente($usuario);
    }

    public function revogar(Usuario $usuario, PermissaoUsuario $delegacao): bool
    {
        return $this->gestorVigente($usuario);
    }

    private function gestorVigente(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->temEncargoVigente($pessoaId, 'CG')
            || $this->capacidades->temEncargoVigente($pessoaId, 'SG');
    }
}
