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

    'mensagens' => [
        /* Gate operacional do transporte: desligado até homologação de contrato/canal/worker/parâmetros 03/08/13. */
        'habilitada' => (bool) env('QUARENTENA_MENSAGENS_HABILITADA', false),
        'evolution_instance' => (string) env('QUARENTENA_EVOLUTION_INSTANCE', 'quarentena'),
        'finalidades_grupo' => ['servico', 'mesa', 'teste_institucional', 'administrativo'],
        'modelos' => [
            'teste_institucional_v1' => [
                'versao' => 1,
                'conteudo' => 'Mensagem de teste institucional sanitizada do Grupo QuarenteNA. Nenhum dado pessoal, contato ou conteúdo privado.',
            ],
        ],
        'max_tentativas' => (int) env('QUARENTENA_MENSAGENS_MAX_TENTATIVAS', 3),
        'backoff_segundos' => [30, 120, 600],
        'rate_limit_por_minuto' => (int) env('QUARENTENA_MENSAGENS_RATE_MIN', 20),
        'circuit_breaker_falhas' => (int) env('QUARENTENA_MENSAGENS_CIRCUITO_FALHAS', 5),
        'circuit_breaker_segundos' => (int) env('QUARENTENA_MENSAGENS_CIRCUITO_SEGUNDOS', 300),
    ],

    'avisos_protocolo' => [
        'habilitado' => (bool) env('QUARENTENA_AVISOS_PROTOCOLO_HABILITADO', false),
        'caminho_caixa' => (string) env('QUARENTENA_AVISOS_PROTOCOLO_CAIXA', '/admin/avisos-protocolo'),
        'reserva_ttl_segundos' => (int) env('QUARENTENA_AVISOS_PROTOCOLO_RESERVA_TTL', 300),
    ],

    'divulgacoes' => [
        'tolerancia_atraso_minutos' => (int) env('QUARENTENA_DIVULGACOES_TOLERANCIA_ATRASO_MIN', 1),
    ],

    'modelos' => [
        'limite_conteudo' => 4000,
        'variaveis' => [
            'nome_grupo' => ['sintetico' => 'Grupo Exemplo'],
            'protocolo' => ['sintetico' => 'PROT-0001'],
            'prazo' => ['sintetico' => '10/01/2027'],
            'categoria' => ['sintetico' => 'servico'],
            'link_portal' => ['sintetico' => 'https://exemplo.invalid/portal'],
        ],
        'comandos_permitidos' => ['ajuda', 'status', 'orientacao'],
        'variaveis_privadas' => ['nome_pessoa', 'email', 'telefone', 'relato', 'contato', 'senha', 'segredo', 'token', 'cpf', 'endereco', 'kit', 'identidade'],
    ],
];
