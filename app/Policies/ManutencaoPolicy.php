<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class ManutencaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    /** Gestão vigente (CG/SG) exigida para registrar/habilitar/cancelar/reprocessar manutenção. */
    public function gerenciar(Usuario $usuario): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->temEncargoVigente($pessoaId, 'CG')
            || $this->capacidades->temEncargoVigente($pessoaId, 'SG');
    }
}
