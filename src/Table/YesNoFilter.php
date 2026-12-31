<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\ModelQuery;

/**
 * Yes, no, or either: YesNoFilter::make('banned_at')->label('Banned'). It
 * asks whether the property is yes, or, when it is not a yes or no itself,
 * whether it has a value. The closure of query() is given a bool.
 */
class YesNoFilter extends Filter
{
    public function is(): string
    {
        return 'yes-no';
    }

    public function default(bool $yes): static
    {
        return $this->with('default', $yes ? 'yes' : 'no');
    }

    public function apply(ModelQuery $query, string $value, Given $given): void
    {
        $yes = $value === 'yes';
        $call = $this->option('query');
        if ($call instanceof Call) {
            Source::narrow($query, $call, $given->and('value', $yes)->and($this->name, $yes), $this->named());
            return;
        }
        $this->yesOrNo($query, $yes);
    }

    public function each(Given $given): array
    {
        return ['yes', 'no'];
    }

    protected function sent(mixed $value): string
    {
        return match ($value) {
            true => 'yes',
            false => 'no',
            default => parent::sent($value),
        };
    }

    public function holds(?string $value): ?bool
    {
        return $value === null ? null : $value === 'yes';
    }

    protected function check(Place $place): void
    {
        $this->checkYesOrNo($place);
    }

    protected function offers(string $value, Given $given): bool
    {
        return $value === 'yes' || $value === 'no';
    }

    protected function compare(ModelQuery $query, string $value): void
    {
        $this->yesOrNo($query, $value === 'yes');
    }
}
