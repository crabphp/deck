<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Input\Models;
use Crab\Deck\Input\Select;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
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
 *
 * When there are more than fit a list, they are searched on the server.
 */
class SelectFilter extends Filter
{
    private const string BETWEEN = ',';

    /**
     * With more choices than these nobody is told how many rows each has, as each is a question to the database.
     */
    private const int COUNTED = 12;

    /**
     * @var list<array{value: string, label: string}> The property's enum's, when nothing else is said.
     */
    private array $cases = [];

    /**
     * The column that holds the key of what the row belongs to.
     */
    private ?string $foreignKey = null;
    private ?Models $models = null;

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
     *
     * @param string|int|list<string|int|\BackedEnum>|\BackedEnum|\Closure $default A list where several may be chosen.
     */
    public function default(string|int|array|\BackedEnum|\Closure $default): static
    {
        return $this->with('default', $default);
    }

    /**
     * Lets people choose several at once, and keeps the rows of any of them. The closure of query() is then given a list:
     *
     *     SelectFilter::make('size')->multiple()->options(['s' => 'Small', 'l' => 'Large'])
     *         ->query(fn (GameQuery $games, array $size) => $games->ofSizes($size))
     */
    public function multiple(bool $multiple = true): static
    {
        return $this->with('multiple', $multiple);
    }

    /**
     * What each of the models the rows belong to is called, where a property alone does not tell them apart, and the
     * properties that are searched then:
     *
     *     SelectFilter::make('host.username')
     *         ->optionLabel(fn (User $user): string => $user->username ?? $user->email, 'username', 'email')
     */
    public function optionLabel(\Closure $label, string ...$searched): static
    {
        return $this->with('optionLabel', [$label, array_values($searched)]);
    }

    /**
     * What there is of the models for a search; null when it offers none that are searched.
     *
     * @internal
     * @return list<array{value: string, label: string}>|null
     */
    public function found(string $search): ?array
    {
        return $this->models?->found($search);
    }

    public function apply(ModelQuery $query, string $value, Given $given): void
    {
        $call = $this->option('query');
        if (!$this->isMany() || !$call instanceof Call) {
            parent::apply($query, $value, $given);
            return;
        }
        $values = explode(self::BETWEEN, $value);
        Source::narrow($query, $call, $given->and('value', $values)->and($this->name(), $values), $this->named());
    }

    /**
     * @return string|list<string>|null
     */
    public function holds(?string $value): string|array|null
    {
        return match (true) {
            !$this->isMany() => $value,
            $value === null => [],
            default => explode(self::BETWEEN, $value),
        };
    }

    public function each(Given $given): ?array
    {
        $values = $this->models !== null ? [] : array_column($this->offered($given), 'value');
        return $values === [] || count($values) > self::COUNTED ? null : $values;
    }

    protected function isMany(): bool
    {
        return $this->option('multiple', false) === true;
    }

    protected function sent(mixed $value): string
    {
        return (
            is_array($value) && $this->isMany()
                ? implode(self::BETWEEN, array_map(parent::sent(...), $value))
                : parent::sent($value)
        );
    }

    protected function isKept(): bool
    {
        return $this->alone && $this->option('default') !== null;
    }

    protected function check(Place $place): void
    {
        if ($this->option('optionLabel') !== null && (!str_contains($this->name, '.') || $this->alone)) {
            throw $place->mistake(
                "{$this->named()} has optionLabel(), which is for what the rows belong to, 'player.name'; options() has its labels in it.",
            );
        }
        if (str_contains($this->name, '.')) {
            $this->follow($place);
            return;
        }
        if ($this->option('query') === null && !$this->alone) {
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
        $wanted = $this->isMany() ? explode(self::BETWEEN, $this->sent($default)) : [$this->sent($default)];
        if (array_diff($wanted, $offered) !== []) {
            throw $place->mistake(
                "{$this->named()} has the default \"{$this->sent($default)}\", which it does not offer.",
            );
        }
    }

    protected function offers(string $value, Given $given): bool
    {
        if ($this->isMany()) {
            $values = explode(self::BETWEEN, $value);
            return (
                count(array_unique($values)) === count($values)
                && array_filter($values, fn(string $one): bool => !$this->hasOne($one, $given)) === []
            );
        }
        return $this->hasOne($value, $given);
    }

    private function hasOne(string $value, Given $given): bool
    {
        if ($this->models !== null) {
            // Asked of the database, as the one chosen may be past those that are listed.
            return $this->models->has($value);
        }
        return in_array($value, array_column($this->offered($given), 'value'), true);
    }

    protected function compare(ModelQuery $query, string $value): void
    {
        if ($this->foreignKey !== null) {
            $this->isMany()
                ? $query->whereIn($this->foreignKey, $this->models?->keys(explode(self::BETWEEN, $value)) ?? [])
                : $query->where($this->foreignKey, $this->models?->keys([$value])[0] ?? null);
            return;
        }
        $column = $this->column ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
        $this->isMany()
            ? $query->whereIn($column->column, explode(self::BETWEEN, $value))
            : $query->where($column->column, $value);
    }

    protected function describe(?string $value, Given $given): array
    {
        if ($this->models === null) {
            $offered = $this->offered($given);
            foreach ($this->isMany() ? $offered : [] as ['value' => $one]) {
                if (str_contains($one, self::BETWEEN)) {
                    throw new \LogicException(
                        "{$this->named()} is multiple() and offers \"{$one}\"; values with a comma cannot be told apart there.",
                    );
                }
            }
            return ['options' => $offered];
        }
        $chosen = $value === null
            ? []
            : $this->models->chosen($this->isMany() ? explode(self::BETWEEN, $value) : [$value]);
        return (
            $this->models->areMany()
                ? ['options' => $chosen, 'search' => true]
                : ['options' => $this->models->found('')]
        );
    }

    /**
     * What it offers of its own.
     *
     * @return list<array{value: string, label: string}>
     */
    private function offered(Given $given): array
    {
        return (
            $this->option('options') === null ? $this->cases : Select::list((array) $this->value('options', $given, []))
        );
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
        if ($this->option('options') !== null) {
            throw $place->mistake("{$this->named()} offers what the rows belong to, and options() besides; keep one.");
        }
        $this->foreignKey = $described->keys()->local;
        [$called, $searched] = $this->option('optionLabel', [null, []]);
        $this->models = Models::prepare(
            Description::of($described->related),
            $label,
            $called,
            $searched,
            $place,
            $this->named(),
        );
    }
}
