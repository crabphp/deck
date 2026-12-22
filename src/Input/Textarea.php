<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

/**
 * Text of several lines.
 */
class Textarea extends Written
{
    public function is(): string
    {
        return 'textarea';
    }
}
