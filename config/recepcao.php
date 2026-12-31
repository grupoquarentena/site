<?php

return [
    /* Gate E2-K/finalidade/antiabuso/chaves: habilitação real só com homologação; padrão desligado. */
    'habilitavel' => (bool) env('QUARENTENA_RECEPCAO_HABILITAVEL', false),
    'categorias' => ['duvida_geral', 'informacoes_na', 'acesso_reuniao', 'outro'],
    'limites' => ['assunto' => 120, 'relato' => 4000, 'contato' => 200],
    'rate_limit_por_minuto' => (int) env('QUARENTENA_RECEPCAO_RATE_MIN', 5),
    'versao_contrato' => '1.0',
    'finalidade' => 'aviso_privado_recepcao',
    'chave_ref' => env('QUARENTENA_RECEPCAO_CHAVE_REF', 'app.key'),
];
