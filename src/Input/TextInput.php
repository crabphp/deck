<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

/**
 * One line of text.
 */
class TextInput extends Written
{
    public function is(): string
    {
        return 'text-input';
    }
}
