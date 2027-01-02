<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\DesignacaoServico;
use App\Models\Usuario;

class DesignacaoServicoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->gestorVigente($usuario, 'leitura');
    }

    public function view(Usuario $usuario, DesignacaoServico $designacao): bool
    {
        return $this->gestorVigente($usuario, 'leitura');
    }

    public function create(Usuario $usuario): bool
    {
        return $this->gestorVigente($usuario);
    }

    public function update(Usuario $usuario, DesignacaoServico $designacao): bool
    {
        return $this->gestorVigente($usuario);
    }

    private function gestorVigente(Usuario $usuario, string $escopo = 'gestao_completa'): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->pode($pessoaId, 'gestao_designacoes', null, $escopo);
    }
}
