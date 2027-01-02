<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\Usuario;

class RecepcaoPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function ver(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'leitura');
    }

    public function controlar(Usuario $usuario): bool
    {
        return $this->pode($usuario, 'gestao_completa');
    }

    /** Envio público habilitado somente quando os gates estão homologados e o controle ligado. */
    public function enviar(): bool
    {
        return false;
    }

    private function pode(Usuario $usuario, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        return $this->capacidades->pode((int) $usuario->pessoa_id, 'gestao_recepcao', null, $escopo);
    }
}
