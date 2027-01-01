<?php

return [
    'default' => env('MAIL_MAILER', 'smtp'),
    'mailers' => [
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', env('SMTP_ADDRESS', 'smtp.gmail.com')),
            'port' => (int) env('MAIL_PORT', env('SMTP_PORT', 587)),
            'username' => env('MAIL_USERNAME', env('SMTP_USERNAME')),
            'password' => env('MAIL_PASSWORD', env('SMTP_PASSWORD')),
            'encryption' => env('MAIL_ENCRYPTION', env('SMTP_ENCRYPTION', 'tls')),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', env('SMTP_DOMAIN')),
        ],
    ],
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'nao-responder@localhost'),
        'name' => env('MAIL_FROM_NAME', 'Grupo QuarenteNA'),
    ],
];
