<?php

return [
    /*
    | Identidade da instalação (D1) — evidência institucional fora do PostgreSQL restaurável.
    | Em produção, o arquivo de estado é provisionado pela instituição antes do bootstrap.
    */
    'instalacao_id' => env('QUARENTENA_INSTALACAO_ID'),

    'estado_dir' => env('QUARENTENA_ESTADO_DIR', storage_path('app/identidade')),

    /*
    | Âncora pública homologada (Ed25519, base64) e identificador do emissor independente.
    | A chave privada correspondente fica fora do Git e dos backups da aplicação.
    */
    'ancora_publica' => env('QUARENTENA_ANCORA_PUBLICA'),
    'ancora_id' => env('QUARENTENA_ANCORA_ID', 'ancora-1'),

    /* Gate D3: criação de conta com credencial inicial só é liberada após decisão institucional. */
    'contas_habilitadas' => (bool) env('QUARENTENA_CONTAS_HABILITADAS', false),

    /* Gate D7: custódia da contingência só é habilitada após decisão institucional (elegíveis, cofre, MFA, prova, TTL, rotação, recuperação). */
    'custodia_habilitada' => (bool) env('QUARENTENA_CUSTODIA_HABILITADA', false),
    'custodia_politica_versao' => env('QUARENTENA_CUSTODIA_POLITICA_VERSAO', ''),
    'custodia_elegiveis' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_CUSTODIA_ELEGIVEIS', ''))), fn ($v) => $v !== '')),
    'custodia_metodos_mfa' => ['totp_sintetico'],
    'custodia_prova_recuperacao_hash' => env('QUARENTENA_CUSTODIA_PROVA_RECUPERACAO_HASH', ''),
    'custodia_ensaio_recuperacao_ok' => (bool) env('QUARENTENA_CUSTODIA_ENSAIO_OK', false),
    'custodia_ttl_horas' => (int) env('QUARENTENA_CUSTODIA_TTL_HORAS', 0),
    'custodia_inatividade_dias' => (int) env('QUARENTENA_CUSTODIA_INATIVIDADE_DIAS', 0),
    'elevacao_segredo_institucional_hash' => env('QUARENTENA_ELEVACAO_SEGREDO_HASH', ''),
    'elevacao_inatividade_minutos' => (int) env('QUARENTENA_ELEVACAO_INATIVIDADE_MINUTOS', 0),
    'elevacao_max_tentativas' => (int) env('QUARENTENA_ELEVACAO_MAX_TENTATIVAS', 5),

    /* Gate D6: delegações excepcionais só são concedidas após decisão institucional (allowlist positiva). */
    'delegacoes_habilitadas' => (bool) env('QUARENTENA_DELEGACOES_HABILITADAS', false),
    'delegacoes_permitidas_d6' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_DELEGACOES_PERMITIDAS_D6', ''))), fn ($v) => $v !== '')),

    /* Gate D5: autoridades confirmadoras homologadas (lista de referências institucionais; vazio = nenhuma confirmação aceita). */
    'confirmadores_d5' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_CONFIRMADORES_D5', ''))), fn ($v) => $v !== '')),

    /* Gate D5: destituição manual só é liberada após decisão institucional (autoridade, prova mínima, fundamento). */
    'destituicao_habilitada' => (bool) env('QUARENTENA_DESTITUICAO_HABILITADA', false),

    /* Chave de integridade (HMAC) do arquivo de estado da instalação. */
    'estado_chave' => env('QUARENTENA_ESTADO_CHAVE', (string) env('APP_KEY')),
];
