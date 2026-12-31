<?php

namespace App\Funcionalidades\Identidade;

use App\Models\DesignacaoServico;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class Capacidades
{
    public function temEncargoVigente(int $pessoaId, string $codigo, ?CarbonInterface $em = null): bool
    {
        $agora = ($em ?? CarbonImmutable::now())->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $codigo)->where('ativo', true))
            ->exists();
    }

    /** Igual a temEncargoVigente, porém bloqueia as designações (FOR UPDATE) para revalidação sob transação. */
    public function travarEConfirmarVigencia(int $pessoaId): bool
    {
        $agora = CarbonImmutable::now()->utc();

        return DesignacaoServico::query()
            ->where('pessoa_id', $pessoaId)
            ->where('status', 'ativo')
            ->where('inicio', '<=', $agora)
            ->where('termino', '>', $agora)
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', ['CG', 'SG'])->where('ativo', true))
            ->lockForUpdate()
            ->first() !== null;
    }
}
