<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class RecuperacaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function redefinir(Usuario $usuario, Usuario $alvo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->temEncargoVigente($pessoaId, 'CG')
            || $this->capacidades->temEncargoVigente($pessoaId, 'SG');
    }
}
