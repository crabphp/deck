<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Given;
use Crab\Tide\DescribedColumn;
use Crab\Tide\DescribedKeys;
use Crab\Tide\DescribedRelation;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * The row a related list stands on, and how the list's rows belong to it: by
 * columns of theirs, or by rows of a table between the two.
 *
 * @internal
 */
final readonly class Owner
{
    private DescribedKeys $keys;

    /**
     * @param Listed|null $listed The resource whose row it is.
     */
    public function __construct(
        private DescribedRelation $relation,
        private Description $related,
        private ?Listed $listed = null,
    ) {
        $this->keys = $relation->keys();
    }

    /**
     * The properties of the list's rows that say whose they are, and say the same in each.
     *
     * @return list<string>
     */
    public function fixed(): array
    {
        if ($this->keys->pivot !== null) {
            return [];
        }
        $columns = array_filter($this->related->columns, fn(DescribedColumn $column): bool => in_array(
            $column->column,
            [$this->keys->foreign, $this->keys->type],
            true,
        ));
        return array_keys($columns);
    }

    /**
     * What makes a new row one of this owner's, by property.
     *
     * @return array<string, mixed>
     */
    public function values(Given $given): array
    {
        $owner = $given->typed($this->relation->model);
        $values = [];
        foreach ($this->fixed() as $name) {
            $values[$name] = $this->related->columns[$name]->column === $this->keys->type
                ? $this->keys->morph
                : $owner->{$this->local()};
        }
        return $values;
    }

    /**
     * What the owner is called.
     */
    public function titleOf(Given $given): ?string
    {
        $owner = $given->typed($this->relation->model);
        return $owner instanceof Model ? $this->listed?->titleOf($owner, $given) : null;
    }

    /**
     * Links a new row to the owner, where a table between the two says who goes with whom.
     */
    public function link(Given $given, int|string $key): void
    {
        $owner = $given->typed($this->relation->model);
        if ($this->keys->pivot !== null && $owner instanceof Model) {
            $owner->attach($this->relation->name, [$key]);
        }
    }

    private function local(): string
    {
        $columns = Description::of($this->relation->model)->columns;
        return (
            array_find(
                $columns,
                fn(DescribedColumn $column): bool => $column->column === $this->keys->local,
            )->name ?? throw new \LogicException(
                "{$this->relation->model} has no property for \"{$this->keys->local}\".",
            )
        );
    }
}
