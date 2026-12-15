<?php

return [
    'public_url' => env('PORTAL_ACCESS_PUBLIC_URL'),
    'expire_minutes' => (int) env('PORTAL_ACCESS_EXPIRE_MINUTES', 60),
    'otp_expire_minutes' => (int) env('PORTAL_ACCESS_OTP_EXPIRE_MINUTES', 10),
    'queue_connection' => env('PORTAL_ACCESS_QUEUE_CONNECTION', 'database'),
    'queue' => env('PORTAL_ACCESS_QUEUE', 'portal-notifications'),
];
