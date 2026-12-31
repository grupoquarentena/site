<?php

namespace App\Policies;

use App\Funcionalidades\Identidade\Capacidades;
use App\Models\SessaoElevada;
use App\Models\Usuario;

class SessaoElevadaPolicy
{
    public function __construct(private readonly Capacidades $capacidades) {}

    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->ativo && $usuario->pessoa?->ativo;
    }

    /** D7: elegibilidade à contingência independe de mandato (conta sem cargo pode elevar se elegível). */
    public function create(Usuario $usuario): bool
    {
        if (! (bool) config('identidade.custodia_habilitada', false)) {
            return false;
        }
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        $elegiveis = config('identidade.custodia_elegiveis', []);

        return is_array($elegiveis) && (in_array((string) $usuario->getAttribute('email'), $elegiveis, true) || in_array((string) $usuario->getKey(), $elegiveis, true));
    }

    /** Revogação: o próprio custodiente da sessão ou CG/SG vigente (autoridade administrativa). */
    public function update(Usuario $usuario, SessaoElevada $elevacao): bool
    {
        if (! $usuario->ativo || ! $usuario->pessoa?->ativo) {
            return false;
        }
        if ((int) $usuario->getKey() === (int) $elevacao->usuario_id) {
            return true;
        }
        $pessoaId = (int) $usuario->pessoa_id;

        return $this->capacidades->pode($pessoaId, 'gestao_designacoes');
    }
}
