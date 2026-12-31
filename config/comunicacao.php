<?php

return [
    /* Hosts públicos autorizados para referências institucionais (validação estática; nunca há requisição ao host). */
    'hosts_permitidos' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_HOSTS_PUBLICOS', 'na.org.br,www.na.org.br'))), fn ($v) => $v !== '')),
];
