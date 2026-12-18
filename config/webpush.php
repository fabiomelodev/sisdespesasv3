<?php

return [
    /*
    | Chaves VAPID usadas para assinar as notificações push.
    | Gere um par com: php artisan app:generate-vapid-keys
    */
    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL', 'mailto:admin@example.com')),
    ],
];
