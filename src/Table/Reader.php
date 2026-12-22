<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Field;
use Crab\Contracts\Database\Query;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;

/**
 * Reads one page of a resource's rows: a query for the rows, one for each
 * relation they are shown with, and before them one for the page's keys
 * when the order is by what is no column of theirs. It holds nothing: what
 * is asked and by whom are arguments.
 *
 * @internal
 */
final readonly class Reader
{
    private const int MOST_WORDS = 8;

    /**
     * @param list<string> $relations What the rows are read with.
     * @param list<string> $counts
     */
    public function __construct(
        private Source $source,
        private array $relations,
        private array $counts,
    ) {}

    /**
     * The rows there are for what was asked, and how many when that is wanted.
     *
     * @param list<string|Call> $searched The paths the search looks in, and the closures that search in a way of their own.
     * @param list<array{Filter, string}> $filters Each with the value that applies.
     */
    public function narrowed(Given $given, string $search, array $searched, array $filters): ModelQuery
    {
        $query = $this->source->start($given);
        foreach ($filters as [$filter, $value]) {
            $filter->apply($query, $value, $given);
        }
        if ($search !== '') {
            $this->search($query, $search, $searched, $given);
        }
        return $query;
    }

    /**
     * @param string $list What this list and its order are called, for the cursor.
     * @param Order|null $order Null for the order of the keys.
     * @return array{list<Model>, string|null} The rows, and the cursor of those that follow.
     */
    public function page(
        ModelQuery $query,
        string $list,
        ?Order $order,
        bool $falling,
        ?string $after,
        int $perPage,
    ): array {
        $key = $this->source->key;
        if ($order?->isOwn() === true && $order->column?->name === $key->name) {
            $order = null;
        }
        $cursor = $after === null
            ? null
            : Cursor::read(
                $after,
                $list,
                static fn(mixed $value): bool => $order === null ? $value === null : $order->holds($value),
                static fn(mixed $value): bool => $key->type === Field::INT ? is_int($value) : is_string($value),
            );
        $own = $order === null || $order->isOwn();
        if ($own) {
            $sorted = $order?->column?->column;
            $this->load($query);
            $from = $query->builder();
            $table = $query->qualifier;
        } else {
            $sorted = $this->sorted($query, $order);
            $table = 'deck_page';
            $from = $query->connection->table($query->builder(), $table);
        }
        $sortedName = $sorted === null ? null : "{$table}.{$sorted}";
        $keyName = "{$table}.{$key->column}";
        $direction = $falling ? 'desc' : 'asc';
        if ($cursor?->lookedUp === true) {
            $row = $sortedName === null ? null : (clone $from)->where($keyName, $cursor->key)->first();
            // It may have been deleted meanwhile, and nobody can say then where it was.
            $cursor = $row === null ? throw Cursor::none() : $cursor->at($row[$sorted]);
        }
        if ($cursor !== null) {
            $cursor->follow($from, $sortedName, $keyName, $falling, $query->connection->driver() === 'sqlite');
        }
        if ($sortedName !== null) {
            $from->orderBy($sortedName, $direction);
        }
        // One more than the page has tells whether others follow.
        $rows = $from
            ->orderBy($keyName, $direction)
            ->limit($perPage + 1)
            ->get();
        $next = null;
        if (count($rows) > $perPage) {
            $rows = array_slice($rows, 0, $perPage);
            $last = $rows[$perPage - 1];
            $next = new Cursor($sorted === null ? null : $last[$sorted], $this->key($last))->write($list);
        }
        if (!$own) {
            return [$this->byKeys(array_map($this->key(...), $rows)), $next];
        }
        return [$query->models($rows), $next];
    }

    /**
     * The rows of these keys that are within reach, by key and in the keys' order, read as a page of the list is.
     *
     * @param list<int|string> $keys
     * @return array<int|string, Model>
     */
    public function rows(array $keys, Given $given): array
    {
        if ($keys === []) {
            return [];
        }
        $query = $this->source->start($given);
        $this->load($query);
        $rows = array_fill_keys($keys, null);
        foreach ($query->whereIn($this->source->key->column, $keys)->get() as $row) {
            $rows[$this->source->keyOf($row)] = $row;
        }
        return array_filter($rows);
    }

    /**
     * Makes the query one of the keys and of the value the rows are put in order by, and tells what that is called.
     */
    private function sorted(ModelQuery $query, Order $order): string
    {
        $query->select($this->source->key->column);
        if ($order->count !== null) {
            $query->withCount($order->count);
            return $order->count;
        }
        if ($order->expression !== null) {
            $query->builder()->selectRaw("({$order->expression}) as deck_sort");
        } elseif ($order->path !== null) {
            $path = Path::in($query, $this->source->model, $order->path);
            is_string($path)
                ? $query->builder()->addSelect("{$path} as deck_sort")
                : $query->builder()->selectSub($path, 'deck_sort');
        }
        return 'deck_sort';
    }

    /**
     * The rows of these keys, in the keys' order.
     *
     * @param list<int|string> $keys
     * @return list<Model>
     */
    private function byKeys(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $query = $this->source->model->model::query();
        $this->load($query);
        $rows = array_fill_keys($keys, null);
        foreach ($query->whereIn($this->source->key->column, $keys)->get() as $row) {
            $rows[$this->source->keyOf($row)] = $row;
        }
        // One may have been deleted since its key was read.
        return array_values(array_filter($rows));
    }

    /**
     * Reads the rows with what they are shown with. They are read whole: the
     * application's Access and closures are given them, and may ask for any of their properties.
     */
    private function load(ModelQuery $query): void
    {
        if ($this->relations !== []) {
            $query->with(...$this->relations);
        }
        if ($this->counts !== []) {
            $query->withCount(...$this->counts);
        }
    }

    /**
     * @param array<string, mixed> $row As the database gave it.
     */
    private function key(array $row): int|string
    {
        $key = $row[$this->source->key->column];
        return $this->source->key->type === Field::INT ? (int) $key : (string) $key;
    }

    /**
     * Keeps the rows that have every word of the search somewhere in what is
     * looked in, and those that a closure of its own finds.
     *
     * @param list<string|Call> $searched
     */
    private function search(ModelQuery $query, string $search, array $searched, Given $given): void
    {
        $words = array_slice(preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search], 0, self::MOST_WORDS);
        $columns = $own = [];
        foreach ($searched as $one) {
            if ($one instanceof Call) {
                $found = $this->searchedBy($one, $search, $given);
                if ($found !== null) {
                    $own[] = $found;
                }
                continue;
            }
            $path = Path::in($query, $this->source->model, $one);
            $columns[] = is_string($path) ? [Cursor::quote($path), []] : ["({$path->toSql()})", $path->bindings()];
        }
        if ($columns === [] && $own === []) {
            // Every search of its own had nothing to look for: nothing is found, and not everything.
            $query->builder()->whereRaw('1 = 0');
            return;
        }
        $key = "{$query->qualifier}.{$this->source->key->column}";
        $query
            ->builder()
            ->where(static function (Query $either) use ($words, $columns, $own, $key): void {
                if ($columns !== []) {
                    $either->where(static function (Query $all) use ($words, $columns): void {
                        foreach ($words as $word) {
                            // What a pattern reads as "anything" is a letter like others here.
                            $like = '%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                            $all->where(static function (Query $any) use ($columns, $like): void {
                                foreach ($columns as [$sql, $bindings]) {
                                    $any->orWhereRaw("{$sql} like ? escape '!'", [...$bindings, $like]);
                                }
                            });
                        }
                    });
                }
                foreach ($own as $found) {
                    $either->orWhereIn($key, $found);
                }
            });
    }

    /**
     * The keys of the rows a closure of its own finds; null when it adds no condition, having nothing to look for.
     */
    private function searchedBy(Call $call, string $search, Given $given): ?Query
    {
        $query = $this->source->model->model::query();
        $query->select($this->source->key->column);
        $before = $query->toSql();
        Source::narrow($query, $call, $given->and('search', $search), 'searchable()');
        return $query->toSql() === $before ? null : $query->builder();
    }
}
