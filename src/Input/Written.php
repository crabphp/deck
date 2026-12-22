<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A field someone writes in.
 */
abstract class Written extends Input
{
    /**
     * An example, shown while the field is empty.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    public function accept(mixed $sent): ?string
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        return is_string($sent) ? $sent : throw new \InvalidArgumentException('takes text');
    }

    public function send(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_scalar($value) && !is_bool($value), $value instanceof \Stringable => (string) $value,
            default => throw $this->cannotHold($value),
        };
    }

    protected function describe(Given $given): array
    {
        return ['placeholder' => $this->value('placeholder', $given)];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if (
            $column !== null
            && !in_array($column->type, [Field::STRING, Field::INT, Field::FLOAT, Field::MIXED], true)
        ) {
            throw $place->mistake("{$this->named()} is for text or a number, and the property is {$column->type}.");
        }
    }
}
