<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Given;
use Crab\Deck\Place;

/**
 * Blocks beside the page's others, and under them where there is no room:
 * Aside::make('Record')->schema(...). It stands at the top of a page, not in
 * another block.
 */
final class Aside extends Group
{
    private function __construct(
        private readonly string $title,
    ) {}

    public static function make(string $title = ''): self
    {
        return new self($title);
    }

    public function is(): string
    {
        return 'aside';
    }

    public function prepare(Place $place): static
    {
        if (str_contains($place->id, '.')) {
            throw $place->mistake("{$this->named()} is inside another block; put it beside that one.");
        }
        return parent::prepare($place);
    }

    public function named(): string
    {
        return $this->title === '' ? 'Aside' : "Aside \"{$this->title}\"";
    }

    protected function describe(Given $given): array
    {
        return ['title' => $this->title === '' ? null : $this->title];
    }
}
