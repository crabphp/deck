<?php

declare(strict_types=1);

return [
    'default' => 'main',
    'connections' => [
        'main' => [
            'dsn' => env('DB_DSN', 'sqlite:' . storage_path('demo.sqlite')),
            'migrations' => dirname(__DIR__) . '/database/migrations',
        ],
    ],
];
