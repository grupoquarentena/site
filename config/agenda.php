<?php

return [
    /* Hosts de Zoom autorizados para link público (validação estática, sem requisição). */
    'hosts_zoom' => array_values(array_filter(array_map('trim', explode(',', (string) env('QUARENTENA_HOSTS_ZOOM', 'zoom.us,www.zoom.us,us02web.zoom.us,us03web.zoom.us,us04web.zoom.us,us05web.zoom.us,us06web.zoom.us'))), fn ($v) => $v !== '')),
];
