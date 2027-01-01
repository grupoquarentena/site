<?php

return [
    /*
     * Gate E3-A/F/P/T continua aberto: a CLI só opera sobre cópias locais
     * autorizadas e sintéticas/homologadas. Nenhum conector ou rede é usado.
     */
    'schema_version' => '1.0.0',
    'finalidade' => 'diagnostico_legado',
    // Chave de verificação da prova externa de autorização (E3-A). Sem ela, negar tudo.
    'chave_verificacao' => env('LEGADO_AUTORIZACAO_CHAVE'),
    'limites' => [
        'bytes_arquivo' => 2 * 1024 * 1024,
        'linhas' => 10000,
        'bytes_linha' => 65536,
        'bytes_celula' => 8192,
        'profundidade_json' => 6,
        'arquivos' => 64,
    ],
    'formatos' => ['csv', 'json', 'txt'],
    'classes' => ['servico', 'kit', 'tesouraria', 'zoom'],
    'acoes' => ['catalogar'],
];
