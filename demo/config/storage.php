<?php

declare(strict_types=1);

return [
    'default' => 'local',
    'disks' => [
        'local' => ['driver' => 'local'],
        // What anyone may see. routes/web.php serves it.
        'public' => ['driver' => 'local', 'root' => storage_path('public'), 'url' => '/files'],
    ],
];
