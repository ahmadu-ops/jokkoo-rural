<?php

// Origines autorisées : variable CORS_ALLOWED_ORIGINS (séparées par des virgules).
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:3000,http://localhost:8081'))
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],   // inclut X-Webhook-Secret et Authorization
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
