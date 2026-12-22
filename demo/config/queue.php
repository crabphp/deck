<?php

declare(strict_types=1);

return [
    // Each waits for a service elsewhere, so one worker does several at once.
    'concurrency' => 3,
    'sleep' => 0.5,
];
