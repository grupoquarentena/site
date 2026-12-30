<?php

namespace App\Policies;

use App\Models\Usuario;

class InicializacaoPolicy
{
    /** Autorização explícita por operação: conta e pessoa ativas, sem mandato prévio (bootstrap D1). */
    public function inicializar(Usuario $usuario): bool
    {
        return $usuario->ativo && $usuario->pessoa !== null && $usuario->pessoa->ativo;
    }
}
