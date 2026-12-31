<?php

namespace App\Policies;

use App\Models\Usuario;

/** D7: elegibilidade institucional da custódia (lista homologada) + conta/pessoa ativas. */
class CustodiaPolicy
{
    public function atuar(Usuario $usuario): bool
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
}
