<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Access;
use Crab\Deck\Action\Act;
use Crab\Deck\Action\CreateAction;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Address;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Show;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\RelationKind;

/**
 * Rows in columns. A resource is given one to describe its list:
 *
 *     return $table
 *         ->columns(Text::make('name')->searchable(), Text::make('plan')->badge()->sortable())
 *         ->filters(SelectFilter::make('plan'))
 *         ->defaultSort('created_at', 'desc');
 *
 * One that stands in an infolist takes its rows from PHP, each an array or
 * an object, and shows them as they are given, all at once:
 *
 *     Table::make('Participants')
 *         ->rows(fn (Room $room, Replays $replays): array => $replays->seats($room))
 *         ->columns(Text::make('seat'), Text::make('player'))
 */
final class Table extends Part
{
    /**
     * Rows on a page when nobody says how many.
     */
    private const int PER_PAGE = 25;

    /**
     * @var list<Show>
     */
    private array $columns = [];

    /**
     * @var list<Filter>
     */
    private array $filters = [];
    private \Closure|Call|null $rowLink = null;

    /**
     * @var array<string, list<Act>> By where they stand. What is left out was not said, and is made for the resource.
     */
    private array $actions = [];

    /**
     * What reads the rows; null when rows() gives them.
     */
    private ?Reader $reader = null;
    private ?Source $source = null;

    /**
     * The resource whose rows they are.
     */
    private ?Listed $listed = null;
    private ?Order $order = null;

    private function __construct(
        private readonly string $title,
    ) {}

    public static function make(string $title = ''): self
    {
        return new self($title);
    }

    public function is(): string
    {
        return 'table';
    }

    public function columns(Show ...$columns): self
    {
        $copy = clone $this;
        $copy->columns = array_values($columns);
        return $copy;
    }

    public function filters(Filter ...$filters): self
    {
        $copy = clone $this;
        $copy->filters = array_values($filters);
        return $copy;
    }

    /**
     * What can be done to each row, on the row. The same actions may be put on the row's page too.
     */
    public function actions(Act ...$actions): self
    {
        return $this->acting(Act::ROW, $actions);
    }

    /**
     * What can be done to several rows at once, that someone chose.
     */
    public function bulkActions(Act ...$actions): self
    {
        return $this->acting(Act::BULK, $actions);
    }

    /**
     * What can be done at the head of the table, to no row. Left out, a resource whose $can has "create" has a
     * CreateAction there; called with nothing, there is none.
     */
    public function headerActions(Act ...$actions): self
    {
        return $this->acting(Act::HEADER, $actions);
    }

    /**
     * Takes the rows from PHP. The closure is given the row the page is
     * about, the person and any service. The columns' closures are given each
     * row as $row.
     */
    public function rows(\Closure $rows): self
    {
        return $this->with('rows', $rows);
    }

    /**
     * Where a row leads, in place of its own page: an address under the
     * panel's, "/r/players/7" or Players::to(7), or a whole one. Null leads nowhere.
     */
    public function rowLink(\Closure $link): self
    {
        $copy = clone $this;
        $copy->rowLink = $link;
        return $copy;
    }

    /**
     * The order until people choose another: a column of the table that can be
     * sorted by, or any property of the model. Without it the newest key is first.
     *
     * @param string $direction "asc" or "desc".
     */
    public function defaultSort(string $column, string $direction = 'asc'): self
    {
        return $this->with('defaultSort', [$column, $direction]);
    }

    public function perPage(int $rows): self
    {
        return $this->with('perPage', $rows);
    }

    /**
     * Says how many rows there are in all. The database counts them each
     * time, which is slow in a large table.
     */
    public function counted(bool $counted = true): self
    {
        return $this->with('counted', $counted);
    }

    /**
     * What is said when there are no rows.
     */
    public function empty(string|\Closure $words): self
    {
        return $this->with('empty', $words);
    }

    /**
     * @internal
     */
    public function hasColumns(): bool
    {
        return $this->columns !== [];
    }

    /**
     * @internal
     */
    public function hasFilters(): bool
    {
        return $this->filters !== [];
    }

    public function named(): string
    {
        return $this->title === '' ? 'Table' : "Table \"{$this->title}\"";
    }

    public function title(Given $given): string
    {
        return $this->title;
    }

    public function prepare(Place $place): static
    {
        if ($this->title === '') {
            throw $place->mistake("a Table has no title; give it one, Table::make('Participants').");
        }
        if ($this->option('rows') === null) {
            throw $place->mistake(
                "{$this->named()} has no rows; give them with rows(), or show those of a resource with Related.",
            );
        }
        foreach (['defaultSort', 'perPage', 'counted'] as $option) {
            if ($this->option($option) !== null) {
                throw $place->mistake(
                    "{$this->named()} has {$option}(), and its rows are made by rows(), which gives them in their order and all at once.",
                );
            }
        }
        if ($this->actions !== []) {
            throw $place->mistake(
                "{$this->named()} has actions, and its rows are made by rows(), so none can be found again to do something to; put them on a Section, or show the rows of a resource.",
            );
        }
        if ($this->filters !== []) {
            throw $place->mistake(
                "{$this->named()} has filters, and its rows are made by rows(); only those of a resource are filtered.",
            );
        }
        $copy = parent::prepare($place);
        $copy->describe($place->in("{$place->in}, {$this->named()}")->columns(null, null));
        return $copy;
    }

    /**
     * The table of a resource's rows, ready to be read.
     *
     * @internal
     * @param Place $place Where closures are given the person, and in a related list the row it stands on.
     */
    public function of(Listed $listed, Source $source, Place $place): self
    {
        if ($this->option('rows') !== null) {
            throw $place->mistake('the table of a resource has rows(); its rows are those of the model. Leave it out.');
        }
        $perPage = $this->option('perPage', self::PER_PAGE);
        if ($perPage < 1 || $perPage > 200) {
            throw $place->mistake("perPage({$perPage}) is not from 1 to 200.");
        }
        $copy = parent::prepare($place);
        $columns = $place->columns($source->model, $source->model->query, $listed);
        $copy->listed = $listed;
        $copy->source = $source;
        $copy->describe($columns);
        $relations = $counts = [];
        foreach ($copy->columns as $column) {
            $relations = [...$relations, ...$column->loads()['relations']];
            $counts = [...$counts, ...$column->loads()['counts']];
        }
        $copy->reader = new Reader(
            $source,
            array_values(array_unique($relations)),
            array_values(array_unique($counts)),
        );
        $copy->filters = [];
        $names = [];
        foreach ($this->filters as $index => $filter) {
            if (isset($names[$filter->name()])) {
                throw $place->mistake("two filters are called \"{$filter->name()}\"; keep one.");
            }
            $names[$filter->name()] = true;
            $copy->filters[] = $filter->prepare($columns->filters()->child($index));
        }
        $copy->order = $copy->defaultOrder($place, $source);
        $copy->actions = $copy->prepareActions($columns);
        return $copy;
    }

    /**
     * The same without what says of each row that it belongs to the one the list stands on: a column of that model's, or
     * its key, and a filter by it.
     *
     * @internal
     * @param list<string> $fixed The properties that say it.
     */
    public function withoutOwner(array $fixed, Description $model): self
    {
        $says = static function (string $name) use ($fixed, $model): bool {
            $relation = $model->relations[explode('.', $name)[0]] ?? null;
            return (
                in_array($name, $fixed, true)
                || str_contains($name, '.')
                && $relation?->kind === RelationKind::BelongsTo
                && in_array(self::property($model, $relation->keys()->local), $fixed, true)
            );
        };
        $copy = clone $this;
        $copy->columns = array_values(array_filter($this->columns, static fn(Show $one): bool => !$says($one->name())));
        $copy->filters = array_values(array_filter(
            $this->filters,
            static fn(Filter $one): bool => !$says($one->name()),
        ));
        return $copy;
    }

    /**
     * Whether two have the same columns, neither having been told others.
     *
     * @internal
     */
    public function hasColumnsOf(self $other): bool
    {
        return $this->columns === $other->columns;
    }

    /**
     * An action of its, by where it stands and its name.
     *
     * @internal
     */
    public function action(string $at, string $name): ?Act
    {
        return array_find($this->actions[$at] ?? [], static fn(Act $act): bool => $act->name === $name);
    }

    /**
     * The rows of these keys that this person may see, by key, read with what the table reads.
     *
     * @internal
     * @param list<int|string> $keys
     * @return array<int|string, Model>
     */
    public function rowsOf(array $keys, Given $given): array
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        return array_filter($reader->rows($keys, $given), fn(Model $row): bool => $this->isFor($row, $given));
    }

    /**
     * @internal
     */
    public function listed(): Listed
    {
        return $this->listed ?? throw new \LogicException("{$this->named()} has no rows of a resource.");
    }

    /**
     * @internal
     */
    public function source(): Source
    {
        return $this->source ?? throw new \LogicException("{$this->named()} has no rows of a resource.");
    }

    public function answer(Given $given, Asked $asked): array
    {
        return $this->reader === null ? $this->made($given, $asked) : $this->read($given, $asked, $this->title($given));
    }

    /**
     * A resource's rows, as the browser is sent them.
     *
     * @internal
     * @return array<string, mixed>
     */
    public function read(Given $given, Asked $asked, string $title): array
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        $columns = $this->columnsFor($given);
        [$sort, $order, $falling] = $this->sorting($asked, $columns);
        [$filters, $applied] = $this->filtering($asked, $given);
        $searched = $labels = [];
        foreach ($columns as $column) {
            $search = $column->search();
            if ($search === false) {
                continue;
            }
            $searched[] = $search instanceof Call ? $search : $column->name();
            $labels[] = $column->heading($given);
        }
        if ($asked->search !== '' && $searched === []) {
            throw new Refused('Nothing in this list can be searched.');
        }
        $query = $reader->narrowed($given, $asked->search, $searched, $applied);
        $total = $this->option('counted', false) === true ? $query->count() : null;
        [$rows, $next] = $reader->page(
            $query,
            "{$this->listed?->name} {$sort}",
            $order,
            $falling,
            $asked->after,
            $this->option('perPage', self::PER_PAGE),
        );
        $byKey = [];
        foreach (array_filter($rows, fn(Model $row): bool => $this->isFor($row, $given)) as $row) {
            $byKey[$this->source?->keyOf($row)] = $row;
        }
        [$heads, $drawn] = $this->table($columns, $byKey, $given);
        $listedSort = in_array(ltrim($sort, '-'), array_column($heads, 'name'), true) ? $sort : null;
        return [
            'title' => $title,
            ...self::said(['search' => $labels === [] ? null : self::words($labels)]),
            'columns' => $heads,
            'filters' => $filters,
            'sort' => $listedSort,
            'actions' => $this->heads(Act::ROW, $given),
            'bulk' => $this->heads(Act::BULK, $given),
            'header' => $this->heads(Act::HEADER, $given),
            'rows' => $drawn,
            'next' => $next,
            ...self::said(['total' => $total, 'empty' => $this->value('empty', $given)]),
        ];
    }

    protected function belongs(): string
    {
        return 'it is a table, for an infolist.';
    }

    /**
     * Prepares the columns, and what a row leads to.
     */
    private function describe(Place $place): void
    {
        if ($this->columns === []) {
            throw $place->mistake('the table has no columns; name them with columns().');
        }
        $columns = $names = [];
        foreach ($this->columns as $index => $column) {
            if (isset($names[$column->name()])) {
                throw $place->mistake("two columns are called \"{$column->name()}\"; keep one.");
            }
            $names[$column->name()] = true;
            $columns[] = $column->prepare($place->child($index));
        }
        $this->columns = $columns;
        if ($this->rowLink instanceof \Closure) {
            $this->rowLink = $place->call($this->rowLink, 'rowLink()', $place->names);
        }
    }

    /**
     * @throws \LogicException for a column there is no order by.
     */
    private function defaultOrder(Place $place, Source $source): ?Order
    {
        [$name, $direction] = $this->option('defaultSort', [$source->key->name, 'desc']);
        if ($direction !== 'asc' && $direction !== 'desc') {
            throw $place->mistake("defaultSort() takes \"asc\" or \"desc\", not \"{$direction}\".");
        }
        foreach ($this->columns as $column) {
            if ($column->name() === $name && $column->order() !== null) {
                return $column->order();
            }
        }
        $column = $source->model->columns[$name] ?? null;
        if ($column === null || $column->hidden || $column->json) {
            throw $place->mistake(
                "defaultSort() names \"{$name}\", which is neither a column of the table that can be sorted by nor a property of {$source->model->model}.",
            );
        }
        return Order::path($name, $column);
    }

    /**
     * The columns this person's table has.
     *
     * @return list<Show>
     */
    private function columnsFor(Given $given): array
    {
        return array_values(array_filter($this->columns, static fn(Show $column): bool => $column->present($given)));
    }

    /**
     * @param list<Show> $columns
     * @return array{string, Order|null, bool} The order's name as the address has it, the order, and whether it falls.
     */
    private function sorting(Asked $asked, array $columns): array
    {
        if ($asked->sort === null) {
            [$name, $direction] = $this->option('defaultSort', [$this->source?->key->name, 'desc']);
            $falling = $direction === 'desc';
            return [($falling ? '-' : '') . $name, $this->order, $falling];
        }
        $falling = str_starts_with($asked->sort, '-');
        $name = $falling ? substr($asked->sort, 1) : $asked->sort;
        foreach ($columns as $column) {
            if ($column->name() === $name && $column->isSortable()) {
                return [$asked->sort, $column->order(), $falling];
            }
        }
        throw new Refused('This list cannot be sorted by ' . Refused::quoted($name) . '.');
    }

    /**
     * @return array{list<array<string, mixed>>, list<array{Filter, string}>} The filters to send, and those that apply.
     */
    private function filtering(Asked $asked, Given $given): array
    {
        $sent = $asked->filters;
        $drawn = $applied = [];
        foreach ($this->filters as $filter) {
            if (!$filter->shown($given)) {
                continue;
            }
            $value = $filter->chosen($sent[$filter->name()] ?? null, $given);
            unset($sent[$filter->name()]);
            $drawn[] = $filter->drawChosen($value, $given);
            if ($value !== null) {
                $applied[] = [$filter, $value];
            }
        }
        if ($sent !== []) {
            throw new Refused('This list has no filter ' . Refused::quoted(array_key_first($sent)) . '.');
        }
        return [$drawn, $applied];
    }

    /**
     * The rows a closure made.
     *
     * @return array<string, mixed>
     */
    private function made(Given $given, Asked $asked): array
    {
        if ($asked->search !== '' || $asked->sort !== null || $asked->filters !== [] || $asked->after !== null) {
            throw new Refused('This table is neither searched, sorted nor filtered.');
        }
        $rows = [];
        foreach ((array) $this->value('rows', $given) as $row) {
            if (!is_array($row) && !is_object($row)) {
                throw new \LogicException(
                    "{$this->named()}: rows() gives a list with a "
                    . get_debug_type($row)
                    . ' in it; a row is an array or an object.',
                );
            }
            $rows[] = $row;
        }
        [$heads, $drawn] = $this->table($this->columnsFor($given), $rows, $given);
        return [
            'title' => $this->title,
            'columns' => $heads,
            'filters' => [],
            'sort' => null,
            'actions' => [],
            'bulk' => [],
            'header' => [],
            'rows' => $drawn,
            'next' => null,
            ...self::said(['empty' => $this->value('empty', $given)]),
        ];
    }

    /**
     * @param list<Show> $columns
     * @param array<int|string, mixed> $rows By key.
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>} The heads of the columns, and the rows.
     */
    private function table(array $columns, array $rows, Given $given): array
    {
        $eachGiven = [];
        foreach ($rows as $key => $row) {
            $eachGiven[$key] =
                $row instanceof Model && $this->reader !== null ? $given->with($row) : $given->and('row', $row);
        }
        foreach ($columns as $column) {
            if (!$column instanceof Computed) {
                continue;
            }
            $values = $column->compute($rows, $given);
            foreach ($eachGiven as $key => $one) {
                $eachGiven[$key] = $one->and($column->place(), $values[$key] ?? null);
            }
        }
        $heads = [];
        foreach ($columns as $column) {
            $values = array_values(array_map($column->read(...), $eachGiven));
            $heads[] = $column->column($given, $values);
        }
        $drawn = [];
        foreach ($eachGiven as $key => $one) {
            $drawn[] = [
                'key' => (string) $key,
                ...self::said(['to' => $this->to($key, $one)]),
                'cells' => array_map(static fn(Show $column): ?array => $column->cell($one), $columns),
                ...$this->can($rows[$key], $one),
            ];
        }
        return [$heads, $drawn];
    }

    private function to(int|string $key, Given $given): ?string
    {
        if ($this->rowLink instanceof Call) {
            $to = $this->rowLink->with($given);
            return $to === null ? null : Address::ofLink((string) $to);
        }
        return $this->listed === null ? null : "/r/{$this->listed->name}/" . rawurlencode((string) $key);
    }

    /**
     * The actions at one of its places, for this person.
     *
     * @return list<array<string, mixed>>
     */
    private function heads(string $at, Given $given): array
    {
        $heads = [];
        foreach ($this->actions[$at] ?? [] as $act) {
            $head = $act->head($given, $this->listed()->resource);
            if ($head !== null) {
                $heads[] = $at === Act::HEADER && !$act->isOn($given) ? [...$head, 'off' => true] : $head;
            }
        }
        return $heads;
    }

    /**
     * What can be done to one row.
     *
     * @return array<string, mixed>
     */
    private function can(mixed $row, Given $given): array
    {
        $can = $off = $links = [];
        foreach ($row instanceof Model && $this->listed !== null ? $this->actions[Act::ROW] ?? [] : [] as $act) {
            $has = $act->forRow($given, $this->listed->resource, $row);
            if ($has === null) {
                continue;
            }
            $can[] = $act->name;
            if ($has['off']) {
                $off[] = $act->name;
            }
            if ($has['link'] !== null) {
                $links[$act->name] = $has['link'];
            }
        }
        return ['can' => $can, ...($off === [] ? [] : ['off' => $off]), ...($links === [] ? [] : ['links' => $links])];
    }

    /**
     * @param array<int|string, Act> $actions
     */
    private function acting(string $at, array $actions): self
    {
        $copy = clone $this;
        $copy->actions[$at] = array_values($actions);
        return $copy;
    }

    /**
     * @param Place $place Where the columns are.
     * @return array<string, list<Act>>
     */
    private function prepareActions(Place $place): array
    {
        $said = $this->actions;
        $makes =
            in_array('create', $this->listed()->resource->can, true) && (!$place->related || $place->owner !== null);
        $said[Act::HEADER] ??= $makes ? [CreateAction::make()] : [];
        $prepared = [];
        foreach ($said as $at => $actions) {
            $prepared[$at] = self::prepared($actions, $place->actions($at));
        }
        return $prepared;
    }

    /**
     * @internal
     * @param list<Act> $actions
     * @return list<Act>
     */
    public static function prepared(array $actions, Place $place): array
    {
        $prepared = $names = [];
        foreach ($actions as $index => $act) {
            if (isset($names[$act->name])) {
                throw $place->mistake("two actions are called \"{$act->name}\"; name one otherwise.");
            }
            $names[$act->name] = true;
            $prepared[] = $act->prepare($place->child($index));
        }
        return $prepared;
    }

    private static function property(Description $model, string $column): ?string
    {
        return array_find($model->columns, static fn(DescribedColumn $one): bool => $one->column === $column)?->name;
    }

    /**
     * Whether the person may see this row. One they may not is left out, so a page may have fewer rows than others.
     */
    private function isFor(Model $row, Given $given): bool
    {
        $access = $given->named('access');
        return (
            $this->listed !== null
            && $access instanceof Access
            && $access->may($given->typed(Person::class), 'see', $this->listed->resource, $row)
        );
    }

    /**
     * What can be searched, as an empty field says it: "Name, email or id".
     *
     * @param non-empty-list<string> $labels
     */
    private static function words(array $labels): string
    {
        $words = array_map(
            // "Name" is a word like others in the middle of a line, and "SHA-1" is not.
            static fn(string $label): string => preg_match('/^\p{Lu}\p{Ll}/u', $label) === 1
                ? mb_strtolower(mb_substr($label, 0, 1)) . mb_substr($label, 1)
                : $label,
            $labels,
        );
        $words[0] = $labels[0];
        $last = array_pop($words);
        return $words === [] ? $last : implode(', ', $words) . " or {$last}";
    }
}
