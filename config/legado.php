<?php

return [
    /*
     * Gate E3-A/F/P/T continua aberto: a CLI só opera sobre cópias locais
     * autorizadas e sintéticas/homologadas. Nenhum conector ou rede é usado.
     * Sem homologação expressa (produção/emissores/chave), nega tudo.
     */
    'schema_version' => '1.0.0',
    'finalidade' => 'diagnostico_legado',
    'producao_habilitada' => filter_var(env('LEGADO_PRODUCAO_HABILITADA', false), FILTER_VALIDATE_BOOLEAN) === true,
    // Chave de verificação da prova externa de autorização (E3-A). Sem ela, negar tudo.
    'chave_verificacao' => env('LEGADO_AUTORIZACAO_CHAVE'),
    // Emissores institucionais confiáveis da prova (lista positiva, sem padrão implícito).
    'emissores_autorizados' => array_values(array_filter(array_map('trim', explode(',', (string) env('LEGADO_EMISSORES_AUTORIZADOS', ''))), fn ($v) => $v !== '')),
    'limites' => [
        'bytes_arquivo' => 512 * 1024,
        'linhas' => 10000,
        'bytes_linha' => 65536,
        'bytes_celula' => 8192,
        'profundidade_json' => 6,
        'arquivos' => 64,
    ],
    'formatos' => ['csv', 'json', 'txt'],
    'classes' => ['servico', 'kit', 'tesouraria', 'zoom', 'metadados'],
    'acoes' => ['catalogar', 'mapear', 'aceitar', 'analisar', 'revisar', 'entregar'],
];
