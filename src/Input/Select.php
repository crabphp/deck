<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\DescribedRelation;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;

/**
 * One of several values, or some of them with many(). A property that is an
 * enum offers its cases; any other says what it offers, by label or as a
 * plain list. A path to a model the row belongs to offers those models, by
 * that property of theirs, and writes the key of the one chosen; a path to
 * models it is linked with through a table between them writes those links:
 *
 *     Select::make('team')->options(['web' => 'Website', 'app' => 'Application'])
 *     Select::make('team')->options(fn (State $state): array => Teams::of($state->kind))
 *     Select::make('player.name')
 *     Select::make('tags.name')
 *
 * When there are more models than fit a list, they are searched on the server.
 */
class Select extends Choice
{
    /**
     * More than this are searched, and not all sent.
     */
    private const int LISTED = 50;

    private ?Description $related = null;

    /**
     * The property of the related model that says what each is called.
     */
    private ?DescribedColumn $by = null;

    /**
     * The relation it writes the links of; null for one that writes a column.
     */
    private ?DescribedRelation $links = null;
    private ?string $said = null;

    public function is(): string
    {
        return 'select';
    }

    /**
     * Several of them, kept as a list.
     */
    public function many(bool $many = true): static
    {
        return $this->with('many', $many);
    }

    /**
     * A choice not made, in words.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    public function isMany(): bool
    {
        return $this->links !== null || $this->option('many', false) === true;
    }

    public function isAfter(): bool
    {
        return $this->links !== null;
    }

    /**
     * Whether it offers other models, and so asks the database.
     */
    public function isOfModels(): bool
    {
        return $this->related !== null;
    }

    /**
     * Whether there are too many to send, and they are searched instead.
     */
    public function isSearched(): bool
    {
        return $this->related !== null && $this->models()->offset(self::LISTED)->limit(1)->get() !== [];
    }

    /**
     * What it offers for a search, or first of all when nothing is searched.
     *
     * @return list<array{value: string, label: string}>
     */
    public function found(string $search, Given $given): array
    {
        if ($this->related === null || $this->by === null) {
            return array_values(array_filter(
                $this->offered($given),
                static fn(array $option): bool => $search === '' || mb_stripos($option['label'], $search) !== false,
            ));
        }
        $query = $this->models();
        foreach (preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            // What a pattern reads as "anything" is a letter like others here.
            $like = '%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->builder()->whereRaw("{$this->by->column} like ? escape '!'", [$like]);
        }
        return $this->labelled($query->limit(self::LISTED));
    }

    /**
     * The labels of what is chosen, which may be none of those that were sent.
     *
     * @param list<string> $values
     * @return list<array{value: string, label: string}>
     */
    public function chosen(array $values): array
    {
        $keys = $this->keys($values);
        return $keys === [] ? [] : $this->labelled($this->models()->whereIn($this->key()->column, $keys));
    }

    public function offered(Given $given): array
    {
        return $this->related === null ? parent::offered($given) : $this->found('', $given);
    }

    public function offersOf(array $values, Given $given): array
    {
        if ($this->related === null) {
            return parent::offersOf($values, $given);
        }
        return array_values(array_intersect($values, array_column($this->chosen($values), 'value')));
    }

    public function accept(mixed $sent): string|array|null
    {
        if (!$this->isMany()) {
            return parent::accept($sent);
        }
        if ($sent === null) {
            return [];
        }
        if (!is_array($sent) || !array_is_list($sent)) {
            throw new \InvalidArgumentException('takes a list of its options');
        }
        $values = [];
        foreach ($sent as $one) {
            $value = parent::accept($one);
            if (is_string($value) && !in_array($value, $values, true)) {
                $values[] = $value;
            }
        }
        return $values;
    }

    public function send(mixed $value): string|array
    {
        if (!$this->isMany()) {
            return parent::send($value);
        }
        return match (true) {
            $value === null => [],
            is_array($value) => array_map(parent::send(...), array_values($value)),
            default => throw $this->cannotHold($value),
        };
    }

    public function read(Model $row): string|bool|array|null
    {
        if ($this->links === null) {
            return parent::read($row);
        }
        $key = $this->key();
        return array_map(
            static fn(Model $one): string => (string) $one->{$key->name},
            $row->related($this->links->name)->orderBy($key->column)->get(),
        );
    }

    public function typed(mixed $value): mixed
    {
        if ($this->related !== null) {
            $keys = $this->keys((array) $value);
            return $this->isMany() ? $keys : $keys[0] ?? null;
        }
        return is_array($value) ? $value : parent::typed($value);
    }

    /**
     * Writes the links, once the row is there.
     */
    public function link(Model $row, mixed $value): void
    {
        if ($this->links !== null) {
            $row->sync($this->links->name, $this->keys((array) $value));
        }
    }

    public function mayBeBlank(): bool
    {
        return $this->isMany() || parent::mayBeBlank();
    }

    protected function find(Place $place, Description $model): ?DescribedColumn
    {
        if (!str_contains($this->name, '.')) {
            return parent::find($place, $model);
        }
        [$name, $label] = explode('.', $this->name, 2);
        $relation = $model->relations[$name] ?? null;
        if ($relation === null || $relation->hidden || $relation->related === null) {
            throw $place->mistake("{$this->named()}: {$model->model} has no relation \"{$name}\" to choose for.");
        }
        $keys = $relation->keys();
        if ($relation->kind->many() ? $keys->pivot === null : $relation->kind !== \Crab\Tide\RelationKind::BelongsTo) {
            throw $place->mistake(
                "{$this->named()}: the rows of \"{$name}\" belong to this one, and are not chosen for it; write them with a Repeater, or show them with Related.",
            );
        }
        if ($this->option('options') !== null) {
            throw $place->mistake("{$this->named()} offers what \"{$name}\" may be, and options() besides; keep one.");
        }
        $this->related = Description::of($relation->related);
        $this->by = $this->related->columns[$label] ?? null;
        if (
            $this->by === null
            || $this->by->hidden
            || $this->by->type !== Field::STRING
            || $this->related->key === null
        ) {
            throw $place->mistake(
                "{$this->named()}: {$this->related->model} has no text \"{$label}\" to be chosen by.",
            );
        }
        $this->said = $name;
        if ($relation->kind->many()) {
            $this->links = $relation;
            $this->name = $name;
            return null;
        }
        $column = array_find(
            $model->columns,
            static fn(DescribedColumn $one): bool => $one->column === $keys->local,
        ) ?? throw $place->mistake("{$this->named()}: {$model->model} has no property for \"{$keys->local}\".");
        $this->name = $column->name;
        return $column;
    }

    public function heading(Given $given): string
    {
        return (string) $this->value('label', $given, Words::label($this->said ?? $this->name));
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($this->related === null && str_contains($this->name, '.')) {
            throw $place->mistake(
                "{$this->named()} follows a relation, and there is no model here; say what it offers with options().",
            );
        }
        if ($this->option('many', false) === true && $this->links === null && $column !== null && !$column->json) {
            throw $place->mistake(
                "{$this->named()} is many(), and the property is {$column->type}, not a list kept with #[Json].",
            );
        }
        if ($this->option('many', false) !== true && $column?->json === true) {
            throw $place->mistake("{$this->named()}: the property is a list; add many().");
        }
        if ($this->related === null) {
            parent::check($place, $column);
        }
    }

    protected function describe(Given $given): array
    {
        $searched = $this->isSearched();
        return [
            'placeholder' => $this->value('placeholder', $given),
            'options' => $this->changing() || $searched ? null : $this->offered($given),
            'many' => $this->isMany(),
            'search' => $searched,
        ];
    }

    private function models(): ModelQuery
    {
        $related = $this->related ?? throw new \LogicException("{$this->named()} offers no models.");
        return $related->model::query()
            ->orderBy((string) $this->by?->column)
            ->orderBy($this->key()->column);
    }

    private function key(): DescribedColumn
    {
        return $this->related->key ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
    }

    /**
     * @param array<mixed> $values
     * @return list<int|string> As the related model holds them, without what can be none.
     */
    private function keys(array $values): array
    {
        $keys = [];
        foreach ($values as $value) {
            $key = $this->key()->type === Field::INT ? filter_var($value, FILTER_VALIDATE_INT) : (string) $value;
            if ($key !== false && $value !== null) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function labelled(ModelQuery $query): array
    {
        $by = $this->by->column ?? '';
        $options = [];
        foreach ($query->pluck($by, $this->key()->column) as $key => $label) {
            $options[] = [
                'value' => (string) $key,
                'label' => $label === null || $label === '' ? "({$key})" : (string) $label,
            ];
        }
        return $options;
    }
}
