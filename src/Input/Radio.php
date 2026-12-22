<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * One of a few values, all of them in sight.
 */
class Radio extends Choice
{
    public function is(): string
    {
        return 'radio';
    }

    protected function describe(Given $given): array
    {
        return ['options' => $this->offered($given)];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        parent::check($place, $column);
        if ($this->changing()) {
            throw $place->mistake("{$this->named()} offers what depends on the form; use a Select, which may change.");
        }
    }
}
