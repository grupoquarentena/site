<?php

return [
    /* Triagem real desabilitada até homologação dos gates (E2-K, allowlist, canal/parâmetros 03/06/11). */
    'habilitada' => (bool) env('QUARENTENA_TRIAGEM_HABILITADA', false),
    /* Resposta mínima manual só com canal/procedimento homologados. */
    'resposta_habilitada' => (bool) env('QUARENTENA_TRIAGEM_RESPOSTA_HABILITADA', false),
    /* Allowlist inicial de tipos de alvo (vazia até homologação); ex.: ['referencia_publica']. */
    'alvos_permitidos' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_TRIAGEM_ALVOS', ''))), fn ($v) => $v !== '')),
    /* Conferentes pessoais legitimados (e-mails) além do Coordenador do Kit vigente (CKI). */
    'conferentes' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_TRIAGEM_CONFERENTES', ''))), fn ($v) => $v !== '')),
];
