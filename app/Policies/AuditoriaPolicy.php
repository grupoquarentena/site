<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Auditoria;
use App\Models\Usuario;

class AuditoriaPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->gestorVigente($usuario);
    }

    public function view(Usuario $usuario, Auditoria $auditoria): bool
    {
        return $this->gestorVigente($usuario);
    }

    private function gestorVigente(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->pode($pessoaId, 'gestao_designacoes', null, 'leitura');
    }
}
