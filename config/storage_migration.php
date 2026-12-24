<?php

return [
    // Independent from the live s3 disk, so changing the application never loses the source credentials.
    'source' => [
        'driver' => 's3',
        'key' => env('MIGRATION_AWS_ACCESS_KEY_ID'),
        'secret' => env('MIGRATION_AWS_SECRET_ACCESS_KEY'),
        'token' => env('MIGRATION_AWS_SESSION_TOKEN'),
        'region' => env('MIGRATION_AWS_REGION', 'us-east-1'),
        'bucket' => env('MIGRATION_AWS_BUCKET'),
        'endpoint' => env('MIGRATION_AWS_ENDPOINT'),
        'url' => env('MIGRATION_AWS_URL'),
        'use_path_style_endpoint' => env('MIGRATION_AWS_PATH_STYLE', false),
        'visibility' => 'private',
        'throw' => true,
    ],
    'destination' => [
        'driver' => 's3',
        'key' => env('MIGRATION_R2_ACCESS_KEY_ID'),
        'secret' => env('MIGRATION_R2_SECRET_ACCESS_KEY'),
        'region' => 'auto',
        'bucket' => env('MIGRATION_R2_BUCKET'),
        'endpoint' => env('MIGRATION_R2_ENDPOINT'),
        'use_path_style_endpoint' => env('MIGRATION_R2_PATH_STYLE', false),
        'visibility' => 'private',
        'throw' => true,
    ],
];
