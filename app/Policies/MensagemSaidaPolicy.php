<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class MensagemSaidaPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'leitura');
    }

    public function configurarDestino(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    public function enviar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    public function reprocessar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    private function pode(Usuario $usuario, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_comunicacao', null, $escopo);
    }
}
