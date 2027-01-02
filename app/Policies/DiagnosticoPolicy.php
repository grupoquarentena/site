<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class DiagnosticoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_comunicacao', 'leitura');
    }

    public function consultar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_comunicacao', 'leitura');
    }

    public function reprocessar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_diagnostico', 'gestao_completa');
    }

    public function reconciliar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_diagnostico', 'gestao_completa');
    }

    private function pode(Usuario $usuario, string $capacidade, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, $capacidade, null, $escopo);
    }
}
