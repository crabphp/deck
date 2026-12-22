<?php

declare(strict_types=1);

return [
    'name' => 'Deck demo',
    // On, since the demo has no Access. It is never served to anyone but this machine.
    'debug' => env('APP_DEBUG', true),
];
