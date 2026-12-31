<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\ModelQuery;

/**
 * One switch, which narrows the rows when it is on:
 *
 *     ToggleFilter::make('no_boxart')->query(fn (GameQuery $games) => $games->withoutBoxart())
 *
 * Without query() it keeps the rows whose property is yes, or has a value.
 */
class ToggleFilter extends Filter
{
    private const string ON = '1';

    public function is(): string
    {
        return 'toggle';
    }

    /**
     * On until someone switches it off.
     */
    public function default(bool $on = true): static
    {
        return $this->with('default', $on ? self::ON : null);
    }

    protected function sent(mixed $value): string
    {
        return match ($value) {
            true => self::ON,
            false => '',
            default => parent::sent($value),
        };
    }

    public function holds(?string $value): bool
    {
        return $value === self::ON;
    }

    protected function given(): array
    {
        return [];
    }

    protected function check(Place $place): void
    {
        $this->checkYesOrNo($place);
    }

    protected function offers(string $value, Given $given): bool
    {
        return $value === self::ON;
    }

    protected function compare(ModelQuery $query, string $value): void
    {
        $this->yesOrNo($query, true);
    }
}
