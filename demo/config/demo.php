<?php

declare(strict_types=1);

return [
    // Milliseconds added to every answer of the panel, to feel it on a slow connection: DEMO_DELAY=100 php demo/cua start.
    'delay' => (int) env('DEMO_DELAY', 0),
];
