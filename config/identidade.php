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

    /* Chave de integridade (HMAC) do arquivo de estado da instalação. */
    'estado_chave' => env('QUARENTENA_ESTADO_CHAVE', (string) env('APP_KEY')),
];
