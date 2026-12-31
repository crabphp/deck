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
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Show;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;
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
     * Rows that are read at once for a file.
     */
    private const int AT_ONCE = 200;

    /**
     * @var list<Show>
     */
    private array $columns = [];

    /**
     * @var list<Filter>
     */
    private array $filters = [];
    private ?Filters $narrowing = null;

    /**
     * @var list<View>
     */
    private array $views = [];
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

    /**
     * Whether it is the list of the resource itself, and not one of its rows on another page.
     */
    private bool $isOwn = false;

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
     * Settings of the list that are often wanted, as tabs over it. They are for the resource's own list, and not for a
     * related one. With counted() each says how many rows it has, which is a question to the database for each.
     */
    public function views(View ...$views): self
    {
        $copy = clone $this;
        $copy->views = array_values($views);
        return $copy;
    }

    /**
     * Sums of all the rows there are for what was asked, under the list. The closure is given their query, and any
     * service, and gives a number or a text by what is counted:
     *
     *     ->summary(fn (GameQuery $games): array => ['stored' => Words::fileSize($games->sum('size'))])
     */
    public function summary(\Closure $summary): self
    {
        return $this->with('summary', $summary);
    }

    /**
     * Lets people take the rows away as a file, those that are chosen or all there are for what was asked, with the
     * columns they see. Access::may() is asked for "export", with the resource and no row.
     */
    public function exportable(bool $exportable = true): self
    {
        return $this->with('exportable', $exportable);
    }

    /**
     * Has a row open its whole page at once, in place of a look at it beside the list.
     */
    public function opensPage(bool $opens = true): self
    {
        return $this->with('whole', $opens);
    }

    /**
     * Draws each row as a line of its own without heads, for a short list beside other things: its picture, its name
     * with what is under() it, and one or two values more.
     */
    public function cards(bool $cards = true): self
    {
        return $this->with('cards', $cards);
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

    protected function called(): string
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
        foreach (['defaultSort', 'perPage', 'counted', 'summary', 'exportable'] as $option) {
            if ($this->option($option) !== null) {
                throw $place->mistake(
                    "{$this->named()} has {$option}(), and its rows are made by rows(), which gives them in their order and all at once.",
                );
            }
        }
        if ($this->views !== []) {
            throw $place->mistake("{$this->named()} has views(), which are for the list of a resource.");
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
        foreach ([
            'label',
            'visible',
            'report',
            'wide',
            'anchor',
            'every',
            'height',
            'span',
            'more',
        ] as $option) {
            if ($this->option($option) !== null) {
                throw $place->mistake(
                    "the table of a resource has {$option}(), which is for what stands on a page; put it on the Related that shows the table there.",
                );
            }
        }
        $named = clone $this;
        $named->source = $source;
        $copy = $named->optioned($place);
        // Views and sums are of the resource's own list; elsewhere it may have other columns and filters.
        $copy->isOwn = !$place->related && $place->page === null;
        $columns = $place->columns($source->model, $source->model->query, $listed);
        $copy->listed = $listed;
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
        $copy->narrowing = Filters::prepare($this->filters, $columns->filters());
        $copy->order = $copy->defaultOrder($place, $source);
        $copy->views = $copy->isOwn ? $this->views : [];
        $labels = [];
        foreach ($copy->views as $view) {
            $view->check($copy->narrowing, self::sorts($copy->columns), $place);
            if (isset($labels[$view->label])) {
                throw $place->mistake("two views are called \"{$view->label}\"; name one otherwise.");
            }
            $labels[$view->label] = true;
        }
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
     * The rows of these keys within this person's reach, by key, read with what the table reads.
     *
     * @internal
     * @param list<int|string> $keys
     * @return array<int|string, Model>
     */
    public function rowsOf(array $keys, Given $given): array
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        return $reader->rows($keys, $given);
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

    /**
     * The views of the list this person has, as the browser is sent them.
     *
     * @internal
     * @return array<string, mixed>
     */
    public function drawViews(Given $given): array
    {
        $drawn = [];
        foreach ($this->viewsFor($given) as $label => $asked) {
            $drawn[] = ['label' => (string) $label, 'query' => $asked->query()];
        }
        return $drawn === [] ? [] : ['views' => $drawn];
    }

    /**
     * @return array<string, Asked> By their names.
     */
    private function viewsFor(Given $given): array
    {
        $filters = $this->narrowing;
        $sorts = $filters === null || $this->views === [] ? [] : self::sorts($this->columnsFor($given));
        $asked = [];
        foreach ($filters === null ? [] : $this->views as $view) {
            $one = $view->asked($filters, $sorts, $given);
            if ($one !== null) {
                $asked[$view->label] = $one;
            }
        }
        return $asked;
    }

    /**
     * How many rows there are in all, in each view, and for each option of a filter; nothing where the list is not
     * counted().
     *
     * @internal
     * @param string|null $of The filter whose options are counted, among the rows that what else was asked leaves; null for the views.
     * @return array<string, mixed> Counts.
     */
    public function counts(Given $given, Asked $asked, ?string $of): array
    {
        if ($this->option('counted', false) !== true) {
            return [];
        }
        if ($of === null) {
            if ($asked->search !== '' || $asked->sort !== null || $asked->filters !== []) {
                throw new Refused('The views of a list are counted as they are; only "of" takes what else was asked.');
            }
            $views = array_map(fn(Asked $view): int => $this->narrow($given, $view)->count(), $this->viewsFor($given));
            return [
                'all' => $this->source()->start($given)->count(),
                ...($views === [] ? [] : ['views' => (object) $views]),
            ];
        }
        $filter = $this->filter($of, $given) ?? throw new Refused(
            'There is no filter ' . Refused::quoted($of) . ' here.',
        );
        $counts = [];
        foreach ($filter->each($given) ?? [] as $value) {
            $with = new Asked($asked->search, null, [...$asked->filters, $of => $value]);
            $counts[$value] = $this->narrow($given, $with)->count();
        }
        return $counts === [] ? [] : ['options' => (object) $counts];
    }

    /**
     * The rows there are for what was asked, before they are put in order.
     */
    private function narrow(Given $given, Asked $asked): ModelQuery
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        $searched = [];
        foreach ($this->searchedFor($given) as $column) {
            $search = $column->search();
            $searched[] = $search instanceof Call ? $search : $column->name();
        }
        if ($asked->search !== '' && $searched === []) {
            throw new Refused('Nothing in this list can be searched.');
        }
        $applied = array_values(array_filter(
            $this->narrowing?->chosen($asked->filters, $given) ?? [],
            static fn(array $one): bool => $one[1] !== null,
        ));
        return $reader->narrowed($given, $asked->search, $searched, $applied);
    }

    /**
     * What the search looks in for this person: the columns, and what is shown with one in its cell.
     *
     * @return list<Show>
     */
    private function searchedFor(Given $given): array
    {
        $searched = [];
        foreach ($this->columnsFor($given) as $column) {
            foreach ([$column, ...$column->parts()] as $one) {
                if ($one->search() === false || !$one->present($given)) {
                    continue;
                }
                $searched[] = $one;
            }
        }
        return $searched;
    }

    /**
     * The first rows that have these words in what the list searches, each with what it is called and what stands with
     * that in the list.
     *
     * @internal
     * @return array{list<array<string, mixed>>, bool} FoundRows, and whether there are more.
     */
    public function found(Given $given, string $words, int $most): array
    {
        if ($this->searchedFor($given) === []) {
            return [[], false];
        }
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        $query = $this->narrow($given, new Asked($words, null, $this->offOf($given)));
        [$sort, $order, $falling] = $this->sorting(new Asked(), []);
        [$rows, $next] = $reader->page($query, $sort, $order, $falling, null, $most);
        $columns = array_filter($this->columnsFor($given), static fn(Show $one): bool => !$one instanceof Computed);
        $found = [];
        foreach ($rows as $row) {
            $key = $this->source()->keyOf($row);
            $with = $given->with($row);
            $cells = array_values(array_filter(array_map(static fn(Show $one): ?array => $one->cell($with), $columns)));
            $title = $this->listed()->titleOf($row, $given);
            $found[] = [
                'key' => (string) $key,
                'title' => $title,
                ...self::said([
                    'text' => self::beside($cells, $title),
                    'picture' =>
                        array_find($cells, static fn(array $cell): bool => isset($cell['picture']))['picture']
                        ?? array_find($cells, static fn(array $cell): bool => isset($cell['image']))['image']
                        ?? null,
                    'to' => $this->to($key, $with),
                ]),
            ];
        }
        return [$found, $next !== null];
    }

    /**
     * Every filter taken off, so that what is looked for everywhere is found also past the defaults of a list.
     *
     * @return array<string, string>
     */
    private function offOf(Given $given): array
    {
        $names = array_filter(
            $this->narrowing?->names() ?? [],
            fn(string $name): bool => $this->filter($name, $given) !== null,
        );
        return array_fill_keys($names, '');
    }

    /**
     * A few words that tell a row from others of its name: what stands under it, or else the next words of its row.
     *
     * @param list<array<string, mixed>> $cells
     */
    private static function beside(array $cells, string $title): ?string
    {
        $under = array_find($cells, static fn(array $cell): bool => isset($cell['under']));
        $next = array_find(
            $cells,
            static fn(array $cell): bool => (
                !isset($cell['image'])
                && !isset($cell['badge'])
                && trim($cell['text']) !== ''
                && $cell['text'] !== $title
            ),
        );
        return $under['under'] ?? $next['text'] ?? null;
    }

    /**
     * Whether this person may take the rows away as a file.
     *
     * @internal
     */
    public function exports(Given $given): bool
    {
        $access = $given->named('access');
        return (
            $this->option('exportable', false) === true
            && $access instanceof Access
            && $access->may($given->typed(Person::class), 'export', $this->listed()->resource, null)
        );
    }

    /**
     * The rows as lines of a file, the names of the columns first. They are read a page at a time, so that a long list is
     * never held whole.
     *
     * @internal
     * @param list<string>|null $names The columns that are wanted; null for all.
     * @param list<string>|null $keys The rows that are wanted; null for all there are for what was asked.
     * @return \Generator<int, list<string|int|float|null>>
     */
    public function lines(Given $given, Asked $asked, ?array $names, ?array $keys): \Generator
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        $columns = $this->columnsFor($given);
        $unknown = array_diff($names ?? [], array_map(static fn(Show $one): string => $one->name(), $columns));
        if ($unknown !== []) {
            throw new Refused('This list has no column ' . Refused::quoted((string) reset($unknown)) . '.');
        }
        [$sort, $order, $falling] = $this->sorting($asked, $columns);
        // Asked for before the first line is sent, so that what is refused is answered as such.
        $query = $this->narrow($given, $asked);
        $columns = array_values(array_filter(
            $columns,
            static fn(Show $one): bool => (
                !$one instanceof Image
                && ($names === null || in_array($one->name(), $names, true))
            ),
        ));
        return $this->written($reader, $given, $columns, $keys, function (?string $after) use (
            $reader,
            $given,
            $asked,
            $sort,
            $order,
            $falling,
            &$query,
        ): array {
            $page = $query ?? $this->narrow($given, $asked);
            $query = null;
            return $reader->page($page, "{$this->listed?->name} {$sort}", $order, $falling, $after, self::AT_ONCE);
        });
    }

    /**
     * @param list<Show> $columns
     * @param list<string>|null $keys
     * @param \Closure(string|null): array{list<Model>, string|null} $page
     * @return \Generator<int, list<string|int|float|null>>
     */
    private function written(Reader $reader, Given $given, array $columns, ?array $keys, \Closure $page): \Generator
    {
        $shows = [];
        foreach ($columns as $column) {
            $shows = [
                ...$shows,
                $column,
                ...array_filter($column->parts(), static fn(Show $one): bool => !$one instanceof Image),
            ];
        }
        yield array_map(static fn(Show $one): string => $one->heading($given), $shows);
        $ids = array_values(array_filter(
            array_map($this->source()->key(...), $keys ?? []),
            static fn(int|string|null $id): bool => $id !== null,
        ));
        $chunks = $keys === null ? null : array_chunk($ids, self::AT_ONCE);
        $after = null;
        do {
            if ($chunks === null) {
                [$rows, $after] = $page($after);
            } else {
                $rows = array_values($reader->rows(array_shift($chunks) ?? [], $given));
            }
            $each = [];
            foreach ($rows as $row) {
                $each[$this->source()->keyOf($row)] = $given->with($row);
            }
            $byKey = array_combine(array_keys($each), $rows);
            foreach ($this->computing($columns, $byKey, $each, $given) as $one) {
                yield array_map(static fn(Show $show): string|int|float|null => $show->plain($one), $shows);
            }
        } while ($after !== null || $chunks !== null && $chunks !== []);
    }

    /**
     * What each row's cells are drawn with, with the values that are computed for all of them at once.
     *
     * @param list<Show> $columns
     * @param array<int|string, mixed> $rows
     * @param array<int|string, Given> $each
     * @return array<int|string, Given>
     */
    private function computing(array $columns, array $rows, array $each, Given $given): array
    {
        foreach ($columns as $column) {
            if (!$column instanceof Computed) {
                continue;
            }
            $values = $column->compute($rows, $given);
            foreach ($each as $key => $one) {
                $each[$key] = $one->and($column->place(), $values[$key] ?? null);
            }
        }
        return $each;
    }

    /**
     * @param list<Show> $columns
     * @return list<string>
     */
    private static function sorts(array $columns): array
    {
        return array_values(array_map(
            static fn(Show $one): string => $one->name(),
            array_filter($columns, static fn(Show $one): bool => $one->isSortable()),
        ));
    }

    /**
     * A filter of a resource's list that this person has.
     *
     * @internal
     */
    public function filter(string $name, Given $given): ?Filter
    {
        return $this->narrowing?->named($name, $given);
    }

    /**
     * A resource's rows, as the browser is sent them.
     *
     * @internal
     * @param string|null $text What is said under its title, in place of the table's own.
     * @return array<string, mixed>
     */
    public function read(Given $given, Asked $asked, string $title, ?string $text = null): array
    {
        $reader = $this->reader ?? throw new \LogicException("{$this->named()} was read before it was prepared.");
        $columns = $this->columnsFor($given);
        [$sort, $order, $falling] = $this->sorting($asked, $columns);
        $chosen = $this->narrowing?->chosen($asked->filters, $given) ?? [];
        $applied = array_values(array_filter($chosen, static fn(array $one): bool => $one[1] !== null));
        $searched = $labels = [];
        foreach ($this->searchedFor($given) as $column) {
            $search = $column->search();
            $searched[] = $search instanceof Call ? $search : $column->name();
            $labels[] = $column->heading($given);
        }
        if ($asked->search !== '' && $searched === []) {
            throw new Refused('Nothing in this list can be searched.');
        }
        $query = $reader->narrowed($given, $asked->search, $searched, $applied);
        $total = $this->option('counted', false) === true ? $query->count() : null;
        // Of a query of its own, as whoever adds it up may narrow it further.
        $summary = !$this->isOwn || $this->option('summary') === null
            ? []
            : (array) $this->value(
                'summary',
                $given->with($reader->narrowed($given, $asked->search, $searched, $applied)),
            );
        [$rows, $next] = $reader->page(
            $query,
            "{$this->listed?->name} {$sort}",
            $order,
            $falling,
            $asked->after,
            $this->option('perPage', self::PER_PAGE),
        );
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$this->source?->keyOf($row)] = $row;
        }
        [$heads, $drawn] = $this->table($columns, $byKey, $given);
        $listedSort = in_array(ltrim($sort, '-'), array_column($heads, 'name'), true) ? $sort : null;
        return [
            'title' => $title,
            ...self::said([
                'text' => $text ?? $this->value('text', $given),
                'search' => $labels === [] ? null : self::words($labels),
            ]),
            'columns' => $heads,
            'filters' => Filters::draw($chosen, $given),
            'sort' => $listedSort,
            'actions' => $this->heads(Act::ROW, $given),
            'bulk' => $this->heads(Act::BULK, $given),
            'header' => $this->heads(Act::HEADER, $given),
            'rows' => $drawn,
            'next' => $next,
            ...self::said([
                'total' => $total,
                'empty' => $this->value('empty', $given),
                'per' => $this->option('perPage', self::PER_PAGE),
                'one' => $this->listed?->one,
                'summary' => $summary === [] ? null : self::sums($summary),
                'whole' => $this->option('whole'),
                'cards' => $this->option('cards'),
            ]),
        ];
    }

    /**
     * @param array<array-key, mixed> $summary
     * @return list<array{value: string, label: string}>
     */
    private static function sums(array $summary): array
    {
        $sums = [];
        foreach ($summary as $label => $value) {
            $sums[] = [
                'value' => is_int($value) || is_float($value) ? Words::amount($value) : (string) $value,
                'label' => (string) $label,
            ];
        }
        return $sums;
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        return $option === 'summary' && $this->source !== null
            ? $place->giving([$this->source->model->query, ...$place->types])->call(
                $closure,
                "summary() of {$this->named()}",
            )
            : parent::call($option, $closure, $place);
    }

    protected function belongs(): string
    {
        return 'it is a table, for an infolist or a page.';
    }

    /**
     * What every part does with its options.
     */
    private function optioned(Place $place): static
    {
        return parent::prepare($place);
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
     * The rows a closure made.
     */
    protected function made(Given $given, Asked $asked): array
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
            'title' => $this->title($given),
            ...self::said(['text' => $this->value('text', $given)]),
            'columns' => $heads,
            'filters' => [],
            'sort' => null,
            'actions' => [],
            'bulk' => [],
            'header' => [],
            'rows' => $drawn,
            'next' => null,
            ...self::said(['empty' => $this->value('empty', $given), 'cards' => $this->option('cards')]),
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
        $eachGiven = $this->computing($columns, $rows, $eachGiven, $given);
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
