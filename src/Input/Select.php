<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\DescribedRelation;
use Crab\Tide\Description;
use Crab\Tide\Model;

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
 * Where one property does not tell them apart, optionLabel() says what each is called.
 */
class Select extends Choice
{
    /**
     * What it offers when it follows a relation.
     */
    private ?Models $models = null;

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

    /**
     * What each of the other models is called, where a property alone does not tell them apart, and the properties that
     * are searched then:
     *
     *     Select::make('player.name')
     *         ->optionLabel(fn (Player $player): string => "{$player->name} ({$player->email})", 'name', 'email')
     */
    public function optionLabel(\Closure $label, string ...$searched): static
    {
        return $this->with('optionLabel', [$label, array_values($searched)]);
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
        return $this->models !== null;
    }

    /**
     * Whether there are too many to send, and they are searched instead.
     */
    public function isSearched(): bool
    {
        return $this->models?->areMany() === true;
    }

    /**
     * What it offers for a search, or first of all when nothing is searched.
     *
     * @return list<array{value: string, label: string}>
     */
    public function found(string $search, Given $given): array
    {
        return (
            $this->models?->found($search) ?? array_values(array_filter(
                $this->offered($given),
                static fn(array $option): bool => $search === '' || mb_stripos($option['label'], $search) !== false,
            ))
        );
    }

    /**
     * The labels of what is chosen, which may be none of those that were sent.
     *
     * @param list<string> $values
     * @return list<array{value: string, label: string}>
     */
    public function chosen(array $values): array
    {
        return $this->models?->chosen($values) ?? [];
    }

    public function offered(Given $given): array
    {
        return $this->models?->found('') ?? parent::offered($given);
    }

    public function inWords(mixed $value, Given $given): ?string
    {
        return $this->models === null
            ? parent::inWords($value, $given)
            : Input::inWords(implode(', ', array_column($this->chosen((array) $value), 'label')), $given);
    }

    public function offersOf(array $values, Given $given): array
    {
        if ($this->models === null) {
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
        $key = $this->models()->key();
        return array_map(
            static fn(Model $one): string => (string) $one->{$key->name},
            $row->related($this->links->name)->orderBy($key->column)->get(),
        );
    }

    public function typed(mixed $value): mixed
    {
        if ($this->models !== null) {
            $keys = $this->models->keys((array) $value);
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
            $row->sync($this->links->name, $this->models()->keys((array) $value));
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
        [$called, $searched] = $this->option('optionLabel', [null, []]);
        $this->models = Models::prepare(
            Description::of($relation->related),
            $label,
            $called,
            $searched,
            $place,
            $this->named(),
        );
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
        if ($this->models === null && $this->option('optionLabel') !== null) {
            throw $place->mistake(
                "{$this->named()} has optionLabel(), which is for the rows of another model, 'player.name'; options() has its labels in it.",
            );
        }
        if ($this->models === null && str_contains($this->name, '.')) {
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
        if ($this->models === null) {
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

    private function models(): Models
    {
        return $this->models ?? throw new \LogicException("{$this->named()} offers no models.");
    }
}
