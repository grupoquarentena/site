<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class AvisoProtocoloPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function consultarPendencias(Usuario $usuario): bool
    {
        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_comunicacao', null, 'leitura')
            && $this->capacidades->travarEConfirmarVigencia((int) $usuario->pessoa_id);
    }
}
