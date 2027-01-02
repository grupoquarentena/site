<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\RotinaProgramada;
use App\Models\Usuario;

/** Ações separadas por dono de módulo (catálogo do servidor); nunca conceder por herança de cargo. */
class RotinaPolicy
{
    public const ACOES = ['editarAgenda', 'editarModelo', 'editarDestino', 'habilitar', 'disparar'];

    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $this->pode($usuario, null, 'gestao_comunicacao', 'leitura');
    }

    public function editarAgenda(Usuario $usuario, ?RotinaProgramada $rotina): bool
    {
        return $this->acao($usuario, $rotina, 'agenda');
    }

    public function editarModelo(Usuario $usuario, ?RotinaProgramada $rotina): bool
    {
        return $this->acao($usuario, $rotina, 'modelo');
    }

    public function editarDestino(Usuario $usuario, ?RotinaProgramada $rotina): bool
    {
        return $this->acao($usuario, $rotina, 'destino');
    }

    public function habilitar(Usuario $usuario, ?RotinaProgramada $rotina): bool
    {
        return $this->acao($usuario, $rotina, 'habilitar');
    }

    public function disparar(Usuario $usuario, ?RotinaProgramada $rotina): bool
    {
        return $this->acao($usuario, $rotina, 'disparar');
    }

    private function acao(Usuario $usuario, ?RotinaProgramada $rotina, string $acao): bool
    {
        if (! $rotina instanceof RotinaProgramada) {
            return false;
        }
        $prefixo = match ((string) $rotina->dono_modulo) {
            'comunicacao' => '',
            'financeiro' => 'financeiro_',
            'kit' => 'kit_',
            default => null,
        };
        if ($prefixo === null) {
            return false;
        }

        return $this->pode($usuario, $rotina, 'rotina_'.$prefixo.$acao, 'gestao_completa');
    }

    private function pode(Usuario $usuario, ?RotinaProgramada $rotina, string $capacidade, string $escopo): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }

        $codigos = Capacidades::MATRIZ[$capacidade] ?? [];

        return $this->capacidades->pode((int) $usuario->pessoa_id, $capacidade, null, $escopo)
            && $this->capacidades->travarEConfirmarEncargo((int) $usuario->pessoa_id, $codigos);
    }
}
