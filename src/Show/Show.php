<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Database\Field;
use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Table\Order;
use Crab\Deck\Table\Path;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * What shows one value of a row, in a table and in an infolist alike. It
 * names a property of the model, or one of a model it belongs to:
 * "author.name". How the value is written comes from the property's type,
 * and format() says otherwise.
 */
abstract class Show extends Block
{
    /**
     * What is said once for a whole column of a table, and so is given no row.
     */
    private const array ONCE = ['label', 'help'];

    /**
     * @var class-string<Model>|null The row's class; null until prepared, and where PHP makes the rows.
     */
    private ?string $model = null;
    private ?DescribedColumn $column = null;
    private ?Order $order = null;
    private ?\DateTimeZone $zone = null;

    /**
     * @var array{relations: list<string>, counts: list<string>}
     */
    private array $loads = ['relations' => [], 'counts' => []];

    final public function __construct(
        protected readonly string $name,
    ) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string|\Closure $label): static
    {
        return $this->with('label', $label);
    }

    /**
     * A line under the value.
     */
    public function help(string|\Closure $help): static
    {
        return $this->with('help', $help);
    }

    /**
     * More words for whoever points at the value.
     */
    public function tooltip(string|\Closure $tooltip): static
    {
        return $this->with('tooltip', $tooltip);
    }

    /**
     * What stands where there is no value.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    /**
     * How the value is written, in place of what its type says. The closure
     * is given it as $value, and is not asked when there is none.
     */
    public function format(\Closure $format): static
    {
        return $this->with('format', $format);
    }

    /**
     * The value itself, for one that no row holds: on a page, or of what the row of an infolist is. The closure is given
     * what there is where it stands:
     *
     *     Text::make('counted_at')->state(fn (GrowthReport $growth): \DateTimeImmutable => $growth->countedAt())
     *
     * It is asked as the page is drawn, so what takes long is for a Stats, which is asked for later. A table asks for
     * all its rows at once, with Computed.
     */
    public function state(mixed $state): static
    {
        return $this->with('state', $state)->with('hasState', true);
    }

    /**
     * In a table, whether the search looks in this column. A closure searches
     * in a way of its own, as another choice beside the other columns, and
     * finds nothing by adding no condition:
     *
     *     Text::make('id')->searchable(fn (UserQuery $users, string $search) => ctype_digit($search)
     *         ? $users->where('id', (int) $search)
     *         : $users)
     */
    public function searchable(bool|\Closure $searchable = true): static
    {
        return $this->with('searchable', $searchable);
    }

    /**
     * In a table, whether people may put the rows in this column's order.
     */
    public function sortable(bool $sortable = true): static
    {
        return $this->with('sortable', $sortable);
    }

    /**
     * In a table, lets people hide the column, or show it when it is not shown at first.
     */
    public function toggleable(bool $shown = true): static
    {
        return $this->with('toggleable', $shown);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function named(): string
    {
        return parent::named() . " \"{$this->name}\"";
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $copy->zone = $this->option('zone') ?? $place->zone();
        $hasState = $this->option('hasState', false);
        if ($hasState && $place->once !== null) {
            throw $place->mistake(
                "{$this->named()} has state(), which a table would ask once a row; give the values of all rows at once with Computed::make('{$this->name}', fn (array \$rows): array => ...).",
            );
        }
        if ($place->once === null) {
            foreach (['searchable', 'sortable', 'toggleable'] as $option) {
                if ($this->option($option) !== null) {
                    throw $place->mistake("{$this->named()} is {$option}(), which is for a column of a table.");
                }
            }
        }
        if ($hasState) {
            // Only the value itself says what it is.
            $copy->column = new DescribedColumn($this->name, $this->name, Field::MIXED, true, null, false, null, false);
            $copy->check($place, $copy->column);
            return $copy;
        }
        if ($place->model === null) {
            if ($place->once === null) {
                throw $place->mistake(
                    "{$this->named()} shows a value of a row, and there is none here; give the value with state().",
                );
            }
            foreach (['searchable', 'sortable'] as $option) {
                if ($this->option($option, false) !== false) {
                    throw $place->mistake(
                        "{$this->named()} is {$option}(), and the rows are made by rows(); only those of a resource are searched and sorted.",
                    );
                }
            }
            // Only the rows themselves can say what they hold.
            $copy->column = new DescribedColumn($this->name, $this->name, Field::MIXED, true, null, false, null, false);
            $copy->check($place, $copy->column);
            return $copy;
        }
        $copy->model = $place->model->model;
        $copy->column = $copy->find($place, $place->model);
        $copy->check($place, $copy->column);
        $copy->order = $copy->orderBy($place, $place->model);
        if ($this->option('sortable', false) === true && $copy->order === null) {
            throw $place->mistake("{$this->named()} is sortable(), and {$copy->unordered()}.");
        }
        if ($this->option('searchable') === true) {
            $copy->checkSearch($place, $place->model);
        }
        return $copy;
    }

    /**
     * The relations and counts the row must be read with.
     *
     * @return array{relations: list<string>, counts: list<string>}
     */
    public function loads(): array
    {
        return $this->loads;
    }

    public function draw(Given $given): ?array
    {
        if (!$this->shown($given)) {
            return null;
        }
        $given = $given->and('value', $this->read($given));
        $value = $given->named('value');
        $empty = $value === null || $value === '';
        return [
            'is' => $this->is(),
            'name' => $this->name,
            'label' => $this->heading($given),
            ...self::said(['help' => $this->value('help', $given), ...$this->describe()]),
            'value' => $empty ? null : $this->filled($value, $given),
            ...self::said(['placeholder' => $empty ? $this->value('placeholder', $given) : null]),
        ];
    }

    /**
     * The value as a table's cell; null when there is nothing to say.
     *
     * @return array<string, mixed>|null
     */
    public function cell(Given $given): ?array
    {
        if (!$this->shown($given)) {
            return null;
        }
        $value = $this->read($given);
        $given = $given->and('value', $value);
        if ($value !== null && $value !== '') {
            return $this->filled($value, $given);
        }
        $placeholder = $this->value('placeholder', $given);
        return $placeholder === null ? null : ['text' => (string) $placeholder, 'color' => Color::Gray->value];
    }

    /**
     * Whether this person's table has the column at all. One whose visible()
     * asks about the row is there, with nothing in the cells of some.
     */
    public function present(Given $given): bool
    {
        $visible = $this->option('visible');
        return $visible instanceof Call && $this->perRow($visible) || $this->shown($given);
    }

    /**
     * The head of the column.
     *
     * @param list<mixed> $values What this page has in it.
     * @return array<string, mixed>
     */
    public function column(Given $given, array $values): array
    {
        $toggleable = $this->option('toggleable');
        return [
            'name' => $this->name,
            'label' => $this->heading($given),
            'is' => $this->is(),
            ...self::said([
                'help' => $this->value('help', $given),
                'sortable' => $this->isSortable(),
                'end' => $this->isAmount($values),
                'mono' => $this->option('mono', false),
                'toggleable' => $toggleable !== null,
                'off' => $toggleable === false,
            ]),
        ];
    }

    public function isSortable(): bool
    {
        return $this->option('sortable', false) === true;
    }

    /**
     * How rows are put in the order of this value; null when they cannot be.
     */
    public function order(): ?Order
    {
        return $this->order;
    }

    /**
     * How the search looks here: not at all, in the value, or as a closure says.
     */
    public function search(): Call|bool
    {
        return $this->option('searchable', false);
    }

    /**
     * What it is called in the words that say what can be searched.
     */
    public function heading(Given $given): string
    {
        return (string) $this->value('label', $given, Words::label($this->name));
    }

    /**
     * What is shown with it in one cell, such as a line under it, each of which is searched in too when it says so.
     *
     * @internal
     * @return list<Show>
     */
    public function parts(): array
    {
        return [];
    }

    /**
     * The value for a file others read: a number as it is, a date with its zone, and anything else in words.
     *
     * @internal
     */
    public function plain(Given $given): string|int|float|null
    {
        if (!$this->shown($given)) {
            return null;
        }
        $value = $this->read($given);
        return match (true) {
            $value === null, is_int($value), is_float($value) => $value,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            default => $this->text($value, $given->and('value', $value)),
        };
    }

    /**
     * The value as the browser is sent it.
     *
     * @return array<string, mixed>
     */
    abstract protected function write(mixed $value, Given $given): array;

    /**
     * What the block says beside its value: "mono", "big".
     *
     * @return array<string, mixed>
     */
    protected function describe(): array
    {
        return [];
    }

    /**
     * Refuses the options that make no sense for the property's type.
     */
    protected function check(Place $place, DescribedColumn $column): void {}

    protected function names(): array
    {
        return ['value'];
    }

    protected function belongs(): string
    {
        return 'it shows a value, for a table or an infolist. A form has inputs, such as TextInput.';
    }

    protected function text(mixed $value, Given $given): string
    {
        $column = $this->column ?? throw new \LogicException("{$this->named()} was drawn before it was prepared.");
        return $this->option('format') === null
            ? Words::of($value, $column, $this->zone)
            : (string) $this->value('format', $given);
    }

    protected function address(Given $given): ?string
    {
        $link = $this->value('link', $given);
        return $link === null ? null : Address::ofLink((string) $link);
    }

    /**
     * An option that is one thing for every value, or one for each: a map by the value, or a closure.
     */
    protected function choice(string $option, mixed $value, Given $given): mixed
    {
        $choice = $this->value($option, $given);
        if (!is_array($choice)) {
            return $choice;
        }
        $key = match (true) {
            $value instanceof \BackedEnum => $value->value,
            is_bool($value) => (int) $value,
            is_int($value), is_string($value) => $value,
            default => null,
        };
        return $key === null ? null : $choice[$key] ?? null;
    }

    /**
     * Refuses a map that names what is not there, or an enum's case that does not exist.
     */
    protected function checkMap(Place $place, DescribedColumn $column, string $option, \Closure $known): void
    {
        $choice = $this->option($option);
        try {
            $all = is_array($choice) ? $choice : [$choice];
            // A closure has become a Call by now, and is only known when it answers.
            array_map($known, array_filter($all, static fn(mixed $one): bool => is_string($one)));
        } catch (\LogicException $error) {
            throw $place->mistake("{$option}() of {$this->named()}: {$error->getMessage()}");
        }
        if (!is_array($choice) || $column->enum === null) {
            return;
        }
        $enum = $column->enum;
        $cases = array_map(static fn(\BackedEnum $case): string => (string) $case->value, $enum::cases());
        $wrong = array_diff(array_map(strval(...), array_keys($choice)), $cases);
        if ($wrong !== []) {
            throw $place->mistake(
                "{$option}() of {$this->named()} names \"" . reset($wrong) . "\", which {$enum} does not have.",
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function filled(mixed $value, Given $given): array
    {
        return [...$this->write($value, $given), ...self::said(['tip' => $this->tip($value, $given)])];
    }

    /**
     * A date as this value is written.
     */
    protected function date(\DateTimeInterface $date, string $format = Words::DATE): string
    {
        return Words::date($date, $this->zone, $format);
    }

    private function perRow(Call $call): bool
    {
        return $call->asks('value') || $call->asks('row') || $this->model !== null && $call->takes($this->model);
    }

    /**
     * What is said to whoever points at the value.
     */
    protected function tip(mixed $value, Given $given): ?string
    {
        $tip = $this->value('tooltip', $given);
        return $tip === null ? null : (string) $tip;
    }

    /**
     * The value, by way of the models on its path.
     */
    public function read(Given $given): mixed
    {
        if ($this->option('hasState', false)) {
            return $this->value('state', $given);
        }
        if ($this->model !== null) {
            $on = $given->typed($this->model);
        } elseif ($this->column !== null) {
            $on = $given->named('row');
        } else {
            throw new \LogicException("{$this->named()} was drawn before it was prepared.");
        }
        foreach (explode('.', $this->name) as $step) {
            if ($on === null) {
                return null;
            }
            $on = $this->model !== null ? $on->{$step} : $this->partOf($on, $step);
        }
        return $on;
    }

    /**
     * A value of a row that PHP made, which is an array, a model or any other object.
     */
    private function partOf(mixed $row, string $step): mixed
    {
        if ($row instanceof Model) {
            $model = Description::of($row::class);
            $hidden = [$model->columns[$step] ?? null, $model->relations[$step] ?? null, $model->counts[$step] ?? null];
            foreach ($hidden as $one) {
                if ($one !== null && $one->hidden) {
                    throw new \LogicException(
                        "{$this->named()}: {$model->model}::\${$step} is #[Hidden], and is never shown.",
                    );
                }
            }
        }
        if (is_array($row) && array_key_exists($step, $row)) {
            return $row[$step];
        }
        if (is_object($row) && property_exists($row, $step)) {
            return $row->{$step};
        }
        throw new \LogicException("{$this->named()}: a row of rows() has no \"{$step}\".");
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        $what = "{$option}() of {$this->named()}";
        return match (true) {
            $option === 'searchable' && $place->query !== null => $place->giving([
                $place->query,
                ...($place->once ?? []),
            ])->call($closure, $what, ['search']),
            $place->once !== null && in_array($option, self::ONCE, true) => $place->giving($place->once)->call(
                $closure,
                $what,
            ),
            default => parent::call($option, $closure, $place),
        };
    }

    /**
     * How to put rows in the order of this value.
     */
    protected function orderBy(Place $place, Description $model): ?Order
    {
        $column = $this->column;
        if ($column === null || $column->json || !Path::within($model, $this->name)) {
            return null;
        }
        return isset($model->counts[$this->name]) ? Order::count($this->name) : Order::path($this->name, $column);
    }

    /**
     * Why there is no such order, for the message.
     */
    protected function unordered(): string
    {
        return 'rows cannot be put in its order: it is a list, or in another database';
    }

    /**
     * Whether what this page has in the column are amounts, which stand at the right.
     *
     * @param list<mixed> $values
     */
    protected function isAmount(array $values): bool
    {
        $column = $this->column;
        if ($column === null || preg_match('/(^|[._])id$/', $this->name) === 1) {
            return false;
        }
        if ($column->type !== Field::MIXED) {
            return in_array($column->type, [Field::INT, Field::FLOAT], true);
        }
        $values = array_filter($values, static fn(mixed $value): bool => $value !== null);
        return (
            $values !== []
            && array_filter($values, static fn(mixed $value): bool => !is_int($value) && !is_float($value)) === []
        );
    }

    /**
     * Refuses a search in what holds no text of its own.
     */
    protected function checkSearch(Place $place, Description $model): void
    {
        $column = $this->column;
        if (
            $column === null
            || !in_array($column->type, [Field::STRING, Field::INT, Field::ENUM, Field::MIXED], true)
            || isset($model->counts[$this->name])
            || !Path::within($model, $this->name)
        ) {
            throw $place->mistake(
                "{$this->named()} is searchable(), and holds no text or number of this database to look in; say how with a closure, searchable(fn (... \$query, string \$search) => ...).",
            );
        }
    }

    /**
     * Follows the path in the models' descriptions, and notes what must be loaded for it.
     */
    protected function find(Place $place, Description $model): DescribedColumn
    {
        $steps = explode('.', $this->name);
        $last = array_pop($steps);
        foreach ($steps as $step) {
            $relation = $model->relations[$step] ?? null;
            if ($relation === null || $relation->hidden) {
                throw $place->mistake("{$this->named()}: {$model->model} has no relation \"{$step}\" to show.");
            }
            if ($relation->related === null || $relation->kind->many()) {
                throw $place->mistake(
                    "{$this->named()}: {$model->model}::\${$step} is not one model of one class, so it has no one value to show.",
                );
            }
            $model = Description::of($relation->related);
        }
        $count = $model->counts[$last] ?? null;
        if ($count !== null && !$count->hidden) {
            if ($steps !== []) {
                throw $place->mistake(
                    "{$this->named()}: a count is shown of the row itself, not of a model it belongs to.",
                );
            }
            $this->loads['counts'][] = $last;
            return new DescribedColumn($last, $last, Field::INT, false, null, false, null, false);
        }
        $column = $model->columns[$last] ?? null;
        if ($column === null) {
            $has = array_filter($model->columns, static fn(DescribedColumn $column): bool => !$column->hidden);
            throw $place->mistake(
                "{$this->named()}: {$model->model} has no \"{$last}\" to show; it has "
                . implode(', ', array_keys($has))
                . '.',
            );
        }
        if ($column->hidden) {
            throw $place->mistake("{$this->named()}: {$model->model}::\${$last} is #[Hidden], and is never shown.");
        }
        if ($steps !== []) {
            $this->loads['relations'][] = implode('.', $steps);
        }
        return $column;
    }
}
