<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Database\Field;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Table\Order;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;

/**
 * A value no column holds. The closure is asked once, for all the rows that
 * are shown at once, so that a list never asks once a row:
 *
 *     Computed::make('storage', fn (array $rows, Storage $storage): array => $storage->used(array_column($rows, 'id')))
 *         ->fileSize()
 *         ->sortBy('(select coalesce(sum(size), 0) from media where media.user_id = users.id)')
 *
 * It answers with the values by their rows' keys, where a row left out has
 * none, or with a list of as many as there are rows, in their order.
 */
class Computed extends Text
{
    /**
     * @param \Closure|null $compute What gives the values. It is only left out by a class of yours that gives its own.
     */
    public static function make(string $name, ?\Closure $compute = null): static
    {
        $computed = parent::make($name);
        return $compute === null ? $computed : $computed->with('compute', $compute);
    }

    /**
     * Lets people sort by the value, and says how the database would work it
     * out: an expression of its SQL, which may name the table of the rows. It
     * is put in the query as it is written, so write it whole and never make
     * it of anything that was sent.
     */
    public function sortBy(string $sql): static
    {
        return $this->with('sortBy', $sql)->sortable();
    }

    public function prepare(Place $place): static
    {
        if ($place->model === null && $place->once === null || $this->option('hasState', false)) {
            throw $place->mistake(
                "{$this->named()} is computed for rows, and there are none here; give a Text its state().",
            );
        }
        return parent::prepare($place);
    }

    /**
     * The values of these rows, by the rows' keys.
     *
     * @param array<int|string, mixed> $rows By key.
     * @return array<int|string, mixed>
     */
    public function compute(array $rows, Given $given): array
    {
        if ($rows === []) {
            return [];
        }
        $compute = $this->option('compute');
        if (!$compute instanceof Call) {
            throw new \LogicException("{$this->named()} was drawn before it was prepared.");
        }
        $values = $compute->with($given->and('rows', array_values($rows)));
        if (!is_array($values)) {
            throw new \LogicException(
                "{$this->named()} gives a " . get_debug_type($values) . ' for the rows, not an array of their values.',
            );
        }
        if (array_is_list($values) && count($values) === count($rows)) {
            return array_combine(array_keys($rows), $values);
        }
        if ($values !== [] && array_is_list($values) && array_intersect_key($values, $rows) === []) {
            throw new \LogicException(
                "{$this->named()} gives a list of "
                . count($values)
                . ' for '
                . count($rows)
                . ' rows, so it cannot be told whose each is: give one for each row, or give them by the rows\' keys.',
            );
        }
        return $values;
    }

    /**
     * Where a request keeps the values, for the row that is drawn.
     */
    public function place(): string
    {
        return "computed {$this->id()}";
    }

    public function read(Given $given): mixed
    {
        return $given->named($this->place());
    }

    protected function find(Place $place, Description $model): DescribedColumn
    {
        return new DescribedColumn($this->name, $this->name, Field::MIXED, true, null, false, null, false);
    }

    protected function check(Place $place, DescribedColumn $column): void
    {
        if (!$this->option('compute') instanceof Call) {
            throw $place->mistake("{$this->named()} says nothing of how it is computed; give it a closure.");
        }
        parent::check($place, $column);
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        // It is asked for all the rows, so there is no one row to give it.
        return (
            $option === 'compute'
                ? $place->giving(
                    $place->once ?? array_values(array_filter(
                        $place->types,
                        static fn(string $type): bool => $type !== $place->model?->model,
                    )),
                )->call($closure, "the closure of {$this->named()}", ['rows'])
                : parent::call($option, $closure, $place)
        );
    }

    protected function orderBy(Place $place, Description $model): ?Order
    {
        $sql = $this->option('sortBy');
        return $sql === null ? null : Order::expression($sql);
    }

    protected function checkSearch(Place $place, Description $model): void
    {
        throw $place->mistake(
            "{$this->named()} is searchable(), and no column holds it; say how with a closure, searchable(fn (... \$query, string \$search) => ...).",
        );
    }

    protected function unordered(): string
    {
        return 'no column holds it; say how to sort by it with sortBy()';
    }
}
