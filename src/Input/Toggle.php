<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * Yes or no. What it shows or hides is switched in the browser at once.
 */
class Toggle extends Input
{
    public function is(): string
    {
        return 'toggle';
    }

    public function accept(mixed $sent): bool
    {
        return is_bool($sent) ? $sent : throw new \InvalidArgumentException('takes yes or no');
    }

    public function inWords(mixed $value, Given $given): string
    {
        return $value === true ? 'on' : 'off';
    }

    public function send(mixed $value): bool
    {
        return is_bool($value ?? false) ? $value ?? false : throw $this->cannotHold($value);
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($column !== null && $column->type !== Field::BOOL) {
            throw $place->mistake("{$this->named()} is for yes or no, and the property is {$column->type}.");
        }
    }
}
