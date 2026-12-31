<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Field;
use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\ModelQuery;

/**
 * What the rows of a table can be narrowed by. It is named after a property
 * of the model, or after anything when query() says what it does.
 */
abstract class Filter extends Block
{
    /**
     * The property it is named after; null when it is after none.
     */
    protected ?DescribedColumn $column = null;

    /**
     * Whether it narrows no rows itself, and what is chosen is given to the closures of a page or a chart.
     */
    protected bool $alone = false;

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
     * How the rows are narrowed, in place of comparing the property. The
     * closure is given the model's query, and what was chosen as $value or by
     * the filter's own name:
     *
     *     SelectFilter::make('status')->query(fn (NewsQuery $news, string $status) => $news->withStatus($status))
     */
    public function query(\Closure $query): static
    {
        return $this->with('query', $query);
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
        $column = $place->model->columns[$this->name] ?? null;
        $copy->column = $column;
        $copy->alone = $place->model === null;
        if ($copy->alone && $this->option('query') !== null) {
            throw $place->mistake(
                "{$this->named()} has query(), and there are no rows of its own here: the closures of the page are given what is chosen, as Data.",
            );
        }
        if ($this->option('query') !== null) {
            $copy->check($place);
            return $copy;
        }
        if ($column?->hidden === true) {
            throw $place->mistake("{$this->named()}: the property is #[Hidden], and people would learn what it holds.");
        }
        $copy->check($place);
        return $copy;
    }

    /**
     * What applies: what was asked, or the default when nothing was; null for nothing.
     *
     * @param string|null $asked What the address says; null when it does not name the filter.
     * @throws Refused for what the filter does not offer.
     */
    public function chosen(?string $asked, Given $given): ?string
    {
        $value = $asked === null || $asked === '' && $this->isKept() ? $this->value('default', $given) : $asked;
        if ($value === null || $value === '') {
            return null;
        }
        $value = $this->sent($value);
        if ($this->offers($value, $given)) {
            return $value;
        }
        throw $asked === null
            ? new \LogicException("The default of {$this->named()} is \"{$value}\", which it does not offer.")
            : new Refused("The filter \"{$this->name}\" does not offer " . Refused::quoted($value) . '.');
    }

    /**
     * Narrows the rows to those of the value.
     */
    public function apply(ModelQuery $query, string $value, Given $given): void
    {
        $call = $this->option('query');
        if (!$call instanceof Call) {
            $this->compare($query, $value);
            return;
        }
        Source::narrow($query, $call, $given->and('value', $value)->and($this->name, $value), $this->named());
    }

    /**
     * The filter as the browser is sent it, with what applies now.
     *
     * @return array<string, mixed>
     */
    public function drawChosen(?string $value, Given $given): array
    {
        return [
            'is' => $this->is(),
            'name' => $this->name,
            'label' => (string) $this->value('label', $given, Words::label($this->name)),
            ...$this->describe($value, $given),
            ...self::said(['kept' => $this->isKept(), 'many' => $this->isMany()]),
            ...($this->option('default') === null ? [] : self::said(['default' => $this->chosen(null, $given)])),
            'value' => $value,
        ];
    }

    /**
     * What is chosen, as a closure is given it.
     *
     * @internal
     * @return string|list<string>|bool|null
     */
    public function holds(?string $value): string|array|bool|null
    {
        return $value;
    }

    /**
     * A value as the address has it, for a view of the list that is set to it; empty takes a default off.
     *
     * @internal
     */
    public function written(mixed $value): string
    {
        return $value === null || $value === '' ? '' : $this->sent($value);
    }

    /**
     * How many rows each of what it offers would leave, when that is little enough to be counted.
     *
     * @internal
     * @return list<string>|null The values, or null when they are too many.
     */
    public function each(Given $given): ?array
    {
        return null;
    }

    /**
     * Whether several values may be chosen at once.
     */
    protected function isMany(): bool
    {
        return false;
    }

    /**
     * Whether it always has a value, as what it is for would otherwise be asked with none.
     */
    protected function isKept(): bool
    {
        return false;
    }

    public function draw(Given $given): ?array
    {
        return $this->shown($given) ? $this->drawChosen($this->chosen(null, $given), $given) : null;
    }

    /**
     * Refuses what could never narrow anything.
     */
    abstract protected function check(Place $place): void;

    abstract protected function offers(string $value, Given $given): bool;

    /**
     * Compares the property with the value.
     */
    abstract protected function compare(ModelQuery $query, string $value): void;

    /**
     * What this kind says beside the rest: its options.
     *
     * @return array<string, mixed>
     */
    protected function describe(?string $value, Given $given): array
    {
        return [];
    }

    /**
     * A value as it stands in the address.
     */
    protected function sent(mixed $value): string
    {
        return match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            is_string($value), is_int($value) => (string) $value,
            default => throw new \LogicException("{$this->named()} cannot hold a " . get_debug_type($value) . '.'),
        };
    }

    /**
     * What the closure of query() is given by name, beside the query.
     *
     * @return list<string>
     */
    protected function given(): array
    {
        return ['value', $this->name];
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        if ($option !== 'query' || $place->query === null) {
            return parent::call($option, $closure, $place);
        }
        return $place->giving([$place->query, ...$place->types])->call(
            $closure,
            "query() of {$this->named()}",
            $this->given(),
        );
    }

    protected function belongs(): string
    {
        return 'it narrows the rows of a table, in filters().';
    }

    /**
     * Refuses a filter that is after no property and says nothing of what it does.
     */
    protected function property(Place $place): DescribedColumn
    {
        return (
            $this->column ?? throw $place->mistake(
                "{$this->named()}: {$place->model?->model} has no \"{$this->name}\" to narrow by; name a property, or say what it does with query().",
            )
        );
    }

    /**
     * Narrows by yes or no: a property that is yes or no itself, or one that has a value or has none.
     */
    protected function yesOrNo(ModelQuery $query, bool $yes): void
    {
        $column = $this->column ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
        if ($column->type !== Field::BOOL) {
            $yes ? $query->whereNotNull($column->column) : $query->whereNull($column->column);
            return;
        }
        if ($yes || !$column->nullable) {
            $query->where($column->column, $yes);
            return;
        }
        // Nobody has said yes.
        $query->where(static fn(ModelQuery $no): ModelQuery => $no->where(
            $column->column,
            false,
        )->orWhereNull($column->column));
    }

    protected function checkYesOrNo(Place $place): void
    {
        if ($this->option('query') !== null || $this->alone) {
            return;
        }
        $column = $this->property($place);
        if ($column->type !== Field::BOOL && !$column->nullable) {
            throw $place->mistake(
                "{$this->named()}: the property is {$column->type} and always has a value, so it is never no; say what the filter does with query().",
            );
        }
    }
}
