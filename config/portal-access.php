<?php

return [
    'expire_minutes' => (int) env('PORTAL_ACCESS_EXPIRE_MINUTES', 60),
    'queue_connection' => env('PORTAL_ACCESS_QUEUE_CONNECTION', 'database'),
    'queue' => env('PORTAL_ACCESS_QUEUE', 'portal-notifications'),
];
