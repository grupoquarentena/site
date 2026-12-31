<?php

return [
    /* Janela de alternância pelo próprio par (minutos antes do início; termina no fim da ocorrência). Parâmetro 01/D4 aberto. */
    'janela_antes_minutos' => (int) env('QUARENTENA_ESCALA_JANELA_ANTES_MIN', 30),
];
