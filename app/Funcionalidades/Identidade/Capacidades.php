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
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->where('codigo', $codigo)->where('ativo', true))
            ->exists();
    }

    /** Matriz normativa: capacidades executáveis derivadas do código estável do encargo vigente. */
    public const MATRIZ = [
        'gestao_pessoas' => ['CG', 'SG'],
        'gestao_contas' => ['CG', 'SG'],
        'gestao_encargos' => ['CG', 'SG'],
        'gestao_designacoes' => ['CG', 'SG'],
        'moderacao' => ['MOD'],
        'tesouraria' => ['TR'],
        'kit_ingresso' => ['CKI'],
        'substituicao_rsg' => ['RSG-SUP'],
    ];

    public function pode(int $pessoaId, string $capacidade, ?CarbonInterface $em = null): bool
    {
        $codigos = self::MATRIZ[$capacidade] ?? [];
        foreach ($codigos as $codigo) {
            if ($this->temEncargoVigente($pessoaId, $codigo, $em)) {
                return true;
            }
        }

        return false;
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
            ->whereHas('pessoa', fn ($q) => $q->where('ativo', true))
            ->whereHas('encargo', fn ($q) => $q->whereIn('codigo', ['CG', 'SG'])->where('ativo', true))
            ->lockForUpdate()
            ->first() !== null;
    }
}
