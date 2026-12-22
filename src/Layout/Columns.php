<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Given;
use Crab\Deck\Place;

/**
 * Blocks beside one another, without a title: Columns::make(2)->schema(...).
 */
final class Columns extends Group
{
    /**
     * More would leave each too narrow to read, on the widest page there is.
     */
    private const int MOST = 4;

    private function __construct(
        private readonly int $columns,
    ) {}

    public static function make(int $columns = 2): self
    {
        return new self($columns);
    }

    public function is(): string
    {
        return 'columns';
    }

    public function prepare(Place $place): static
    {
        self::check($this->columns, $place, $this->named());
        return parent::prepare($place);
    }

    /**
     * @internal
     */
    public static function check(int $columns, Place $place, string $named): void
    {
        if ($columns < 1 || $columns > self::MOST) {
            throw $place->mistake("{$named} has {$columns} columns; there are from 1 to " . self::MOST . '.');
        }
    }

    protected function describe(Given $given): array
    {
        return ['columns' => $this->columns];
    }
}
