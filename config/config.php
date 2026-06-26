<?php

declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'u827336332_colaborador',
        'user' => 'u827336332_colaborador',
        'pass' => '21087816861211Next',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'timezone' => 'America/Recife',
        'max_upload_mb' => 3,
    ],
    'integracoes' => [
        'api_key' => 'troque-esta-chave',
        'evolution' => [
            'base_url' => '',
            'instance' => '',
            'api_key' => '',
        ],
        'typebot' => [
            'webhook_url' => '',
        ],
        'sms' => [
            'provider' => 'twilio',
            'twilio' => [
                'account_sid' => '',
                'auth_token' => '',
                'from' => '',
                'messaging_service_sid' => '',
            ],
        ],
    ],
];
