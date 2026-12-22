<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Place;
use Crab\Deck\Show\Sign;
use Crab\Tide\Model;

/**
 * Leads to the form of a row. A resource whose $can has "edit" puts it on a row's page by itself.
 */
class EditAction extends ViewAction
{
    public static function make(string $name = 'edit'): static
    {
        return parent::make($name)->mark(Sign::Edit);
    }

    public function does(): string
    {
        return 'edit';
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $listed = $place->listed;
        $copy->to = $listed === null ? null : static fn(Model $row): string => $listed->to($row) . '/edit';
        return $copy;
    }

    protected function check(Place $place): void
    {
        parent::check($place);
        $place->listed?->mustBeAble('edit', $place, $this->named());
    }
}
