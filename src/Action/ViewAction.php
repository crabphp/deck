<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Sign;
use Crab\Tide\Model;

/**
 * Leads to the page of a row, for a table whose rows open something else, or for whoever looks for a button.
 */
class ViewAction extends LinkAction
{
    /**
     * @var \Closure(Model): string|null
     */
    protected ?\Closure $to = null;

    public static function make(string $name = 'view'): static
    {
        return parent::make($name)->mark(Sign::Eye);
    }

    public function does(): string
    {
        return 'see';
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $listed = $place->listed;
        $copy->to = $listed === null ? null : static fn(Model $row): string => $listed->to($row);
        return $copy;
    }

    protected function link(Given $given, ?Model $row): ?string
    {
        return $this->option('url') !== null || $row === null || $this->to === null
            ? parent::link($given, $row)
            : ($this->to)($row);
    }

    protected function check(Place $place): void
    {
        parent::check($place);
        if ($this->at === self::HEADER) {
            throw $place->mistake("{$this->named()} is about one row, and there is none in a table's head.");
        }
    }
}
