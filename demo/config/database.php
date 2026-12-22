<?php

declare(strict_types=1);

return [
    'default' => 'main',
    'connections' => [
        'main' => [
            'dsn' => env('DB_DSN', 'sqlite:' . storage_path('demo.sqlite')),
            'username' => env('DB_USER'),
            'password' => env('DB_PASSWORD'),
            'migrations' => dirname(__DIR__) . '/database/migrations',
        ],
    ],
];
