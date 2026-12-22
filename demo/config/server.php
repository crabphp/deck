<?php

declare(strict_types=1);

return [
    'address' => 'tcp://127.0.0.1:' . env('DEMO_PORT', '8099'),
    // A cover may have 12 MB.
    'max_body' => 13 * 1024 * 1024,
    'body_timeout' => 120,
];
