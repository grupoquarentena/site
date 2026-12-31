<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class ConfiguracaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'leitura');
    }

    public function update(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    public function createReferencia(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    public function revogarReferencia(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    private function pode(Usuario $usuario, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_configuracao', null, $escopo);
    }
}
