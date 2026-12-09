<?php

$environment = env('ASAAS_ENVIRONMENT', 'sandbox');

return [
    'enabled' => (bool) env('ASAAS_ENABLED', false),
    'environment' => $environment,
    'api_key' => env('ASAAS_API_KEY', ''),
    'webhook_token' => env('ASAAS_WEBHOOK_TOKEN', ''),
    'base_url' => env(
        'ASAAS_BASE_URL',
        $environment === 'production'
            ? 'https://api.asaas.com/v3'
            : 'https://sandbox.asaas.com/api/v3'
    ),
    'timeout' => (int) env('ASAAS_TIMEOUT', 15),
];
