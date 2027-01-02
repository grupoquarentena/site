<?php

return [
    /* Classes de dados/registros com política legal de descarte homologada (parâmetro 03). Vazio = nenhum descarte autorizado. */
    'descarte_classes_homologadas' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_DESCARTE_CLASSES', ''))), fn ($v) => $v !== '')),
];
