<?php

return [
    'url' => env('HONGA_AUTH_URL'),
    'client_id' => env('HONGA_AUTH_CLIENT_ID'),
    'client_secret' => env('HONGA_AUTH_CLIENT_SECRET'),
    'logout_url' => env('HONGA_AUTH_LOGOUT_URL'),
    'host_header' => env('HONGA_AUTH_HOST_HEADER'),
    'webhook_secret' => env('HONGA_WEBHOOK_SECRET'),
    'local_login' => env('HONGA_LOGIN_LOCAL', true),
    'timeout' => 10,
    'services_url' => env('HONGAYETU_FACTURACAO_SERVICOS_URL'),
    'services_host' => env('HONGAYETU_FACTURACAO_SERVICOS_HOST_HEADER'),
    'services_token' => env('HONGAYETU_FACTURACAO_SERVICOS_TOKEN'),
    'billing_url' => env('HONGA_COBRANCA_URL'),
    'billing_host' => env('HONGA_COBRANCA_HOST_HEADER'),
    'billing_token' => env('HONGA_COBRANCA_TOKEN'),
];
