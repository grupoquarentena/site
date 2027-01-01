<?php

return [
    /* Hosts públicos autorizados para referências institucionais (validação estática; nunca há requisição ao host). */
    'hosts_permitidos' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_HOSTS_PUBLICOS', 'na.org.br,www.na.org.br'))), fn ($v) => $v !== '')),

    'integracoes' => [
        /* Integração inicial de saída homologada; adaptadores adicionais entram por decisão própria. */
        'chaves' => ['evolution'],
        'hosts_permitidos' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_INTEGRACOES_HOSTS', ''))), fn ($v) => $v !== '')),
        /* Serviços privados explicitamente autorizados (host ou host:port) — nunca liberar faixa privada inteira. */
        'servicos_privados_autorizados' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_INTEGRACOES_PRIVADOS', ''))), fn ($v) => $v !== '')),
        'ips_privados_autorizados' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_INTEGRACOES_IPS_PRIVADOS', ''))), fn ($v) => $v !== '')),
        'verify_path' => (string) env('QUARENTENA_INTEGRACOES_VERIFY_PATH', '/instance/fetchInstances'),
        'timeout_segundos' => (int) env('QUARENTENA_INTEGRACOES_TIMEOUT', 5),
    ],
];
