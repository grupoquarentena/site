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
}
