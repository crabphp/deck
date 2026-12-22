<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Field;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Input\Select;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\ModelQuery;
use Crab\Tide\RelationKind;

/**
 * One of several values. A property that is an enum offers its cases, and
 * any other says what it offers. A path to a model it belongs to offers
 * those models, by that property of theirs:
 *
 *     SelectFilter::make('plan')
 *     SelectFilter::make('status')->options(['draft', 'published'])->default('draft')
 *     SelectFilter::make('category.name')
 */
class SelectFilter extends Filter
{
    /**
     * More than this are too many to choose from in one list. They are for a search.
     */
    private const int MOST = 500;

    /**
     * @var list<array{value: string, label: string}> The property's enum's, when nothing else is said.
     */
    private array $cases = [];
    /**
     * The column that holds the key of what the row belongs to.
     */
    private ?string $foreignKey = null;
    private ?Description $related = null;

    public function is(): string
    {
        return 'select';
    }

    /**
     * @param array<string|int, string>|\Closure $options A label by each value, or a plain list of values.
     */
    public function options(array|\Closure $options): static
    {
        return $this->with('options', $options);
    }

    /**
     * What is chosen until someone chooses otherwise.
     */
    public function default(string|int|\BackedEnum|\Closure $default): static
    {
        return $this->with('default', $default);
    }

    protected function check(Place $place): void
    {
        if (str_contains($this->name, '.')) {
            $this->follow($place);
            return;
        }
        if ($this->option('query') === null) {
            $this->property($place);
        }
        $enum = $this->column?->enum;
        if ($this->option('options') === null && $enum === null) {
            throw $place->mistake("{$this->named()} offers nothing; say what with options().");
        }
        foreach ($this->option('options') === null && $enum !== null ? $enum::cases() : [] as $case) {
            $this->cases[] = ['value' => (string) $case->value, 'label' => Words::ofCase($case)];
        }
        $options = $this->option('options') ?? $this->cases;
        $default = $this->option('default');
        if ($default === null || $default instanceof Call || $options instanceof Call) {
            return;
        }
        $offered = array_column($this->option('options') === null ? $this->cases : Select::list($options), 'value');
        if (!in_array($this->sent($default), $offered, true)) {
            throw $place->mistake(
                "{$this->named()} has the default \"{$this->sent($default)}\", which it does not offer.",
            );
        }
    }

    protected function offers(string $value, Given $given): bool
    {
        if ($this->related !== null) {
            $key = $this->keyOf($value);
            // Asked of the database, as the one chosen may be past those that are listed.
            return $key !== null && $this->related->model::query()->where($this->key()->column, $key)->exists();
        }
        return in_array($value, array_column($this->offered(null, $given), 'value'), true);
    }

    protected function compare(ModelQuery $query, string $value): void
    {
        if ($this->foreignKey !== null) {
            $query->where($this->foreignKey, $this->keyOf($value));
            return;
        }
        $column = $this->column ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
        $query->where($column->column, $value);
    }

    protected function describe(?string $value, Given $given): array
    {
        return ['options' => $this->offered($value, $given)];
    }

    /**
     * What it offers, and what is chosen now with it.
     *
     * @return list<array{value: string, label: string}>
     */
    private function offered(?string $chosen, Given $given): array
    {
        if ($this->related === null) {
            return (
                $this->option('options') === null
                    ? $this->cases
                    : Select::list((array) $this->value('options', $given, []))
            );
        }
        $key = $this->key()->column;
        $label = (string) substr($this->name, (int) strpos($this->name, '.') + 1);
        $by = $this->related->columns[$label]->column;
        $rows = $this->related->model::query()->orderBy($by)->orderBy($key)->limit(self::MOST)->pluck($by, $key);
        $chosenKey = $chosen === null ? null : $this->keyOf($chosen);
        if ($chosenKey !== null && !array_key_exists($chosenKey, $rows)) {
            $rows[$chosenKey] = $this->related->model::query()->where($key, $chosenKey)->value($by);
        }
        $offered = [];
        foreach ($rows as $value => $text) {
            $words = $text === null || $text === '' ? '' : Words::of($text, $this->related->columns[$label]);
            $offered[] = ['value' => (string) $value, 'label' => $words === '' ? "({$value})" : $words];
        }
        return $offered;
    }

    private function follow(Place $place): void
    {
        [$relation, $label] = explode('.', $this->name, 2);
        $described = $place->model->relations[$relation] ?? null;
        if (
            $described === null
            || $described->hidden
            || $described->kind !== RelationKind::BelongsTo
            || $described->related === null
        ) {
            throw $place->mistake(
                "{$this->named()}: {$place->model?->model} belongs to no \"{$relation}\", so it cannot be narrowed by one.",
            );
        }
        $related = Description::of($described->related);
        $column = $related->columns[$label] ?? null;
        if ($column === null || $column->hidden || $related->key === null) {
            throw $place->mistake("{$this->named()}: {$related->model} has no \"{$label}\" to be chosen by.");
        }
        if ($this->option('options') !== null) {
            throw $place->mistake("{$this->named()} offers what the rows belong to, and options() besides; keep one.");
        }
        $this->foreignKey = $described->keys()->local;
        $this->related = $related;
    }

    private function key(): DescribedColumn
    {
        return $this->related->key ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
    }

    private function keyOf(string $value): int|string|null
    {
        if ($this->key()->type !== Field::INT) {
            return $value;
        }
        $key = filter_var($value, FILTER_VALIDATE_INT);
        return $key === false ? null : $key;
    }
}
