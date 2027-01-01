<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\DesignacaoServico;
use App\Models\Usuario;

class EncerramentoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function encerrar(Usuario $usuario, DesignacaoServico $designacao): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->pode($pessoaId, 'gestao_designacoes', null, 'gestao_completa');
    }
}
