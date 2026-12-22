<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Contracts\Validation\Rule;
use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Form\State;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * What edits one value in a form. It names the property it writes. What the
 * browser sends for it is read by accept(), and refused when it is not what
 * the input gives.
 */
abstract class Input extends Block
{
    /**
     * The property it writes; null in the form of an action, whose values are given to run().
     */
    protected ?DescribedColumn $column = null;

    /**
     * @var class-string<Model>|null
     */
    protected ?string $model = null;

    final public function __construct(
        public protected(set) string $name,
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
     * A line under the field.
     */
    public function help(string|\Closure $help): static
    {
        return $this->with('help', $help);
    }

    public function required(bool|\Closure $required = true): static
    {
        return $this->with('required', $required);
    }

    /**
     * Rules of the framework's or of your own, checked in turn once the field holds something:
     *
     *     TextInput::make('slug')->rules(new Slug())
     */
    public function rules(Rule ...$rules): static
    {
        return $this->with('rules', [...$this->option('rules', []), ...array_values($rules)]);
    }

    /**
     * Changes what was written before it is checked and kept. The closure is given it as $value, and is not asked when
     * there is none:
     *
     *     TextInput::make('sha1')->clean(fn (string $value): string => strtolower($value))
     */
    public function clean(\Closure $clean): static
    {
        return $this->with('clean', $clean);
    }

    /**
     * What the field holds in a new form.
     */
    public function default(mixed $default): static
    {
        return $this->with('default', $default);
    }

    /**
     * Asks the server again when the field changes, for what is shown,
     * required and offered now. The closure may set other fields first:
     *
     *     TextInput::make('title')->live(fn (State $state) => $state->set('slug', Slug::of($state->title)))
     */
    public function live(?\Closure $changed = null): static
    {
        return $this->with('live', $changed ?? true);
    }

    public function isLive(): bool
    {
        return $this->option('live') !== null;
    }

    public function named(): string
    {
        return parent::named() . " \"{$this->name}\"";
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $copy->model = $place->model?->model;
        $copy->column = $place->model === null ? null : $copy->find($place, $place->model);
        $copy->check($place, $copy->column);
        return $copy;
    }

    /**
     * The property it writes, of those the model has.
     */
    protected function find(Place $place, Description $model): ?DescribedColumn
    {
        $column = $model->columns[$this->name] ?? throw $place->mistake(
            "{$this->named()}: {$model->model} has no \"{$this->name}\" to write; it has "
            . implode(', ', array_keys($model->columns))
            . '.',
        );
        if ($column->name === $model->key?->name) {
            throw $place->mistake("{$this->named()}: it is the key of {$model->model}, which nobody writes.");
        }
        return $column;
    }

    public function draw(Given $given): ?array
    {
        if (!$this->present($given)) {
            return null;
        }
        return [
            'is' => $this->is(),
            'id' => $this->id(),
            'name' => $this->name,
            'label' => $this->heading($given),
            ...self::said([
                'help' => $this->value('help', $given),
                'live' => $this->isLive(),
                ...$this->describe($given),
            ]),
        ];
    }

    /**
     * What it is called, on the form and in what is said of it.
     */
    public function heading(Given $given): string
    {
        return (string) $this->value('label', $given, Words::label($this->name));
    }

    /**
     * What a new form starts with, as the browser holds it.
     *
     * @return string|bool|list<mixed>|null
     */
    public function start(Given $given): string|bool|array|null
    {
        return $this->send($this->value('default', $given));
    }

    /**
     * What a row holds in it, as the browser holds it. What is #[Hidden] is not told: the field is empty, and writes
     * nothing until something is written in it.
     *
     * @return string|bool|list<mixed>|null
     */
    public function read(Model $row): string|bool|array|null
    {
        return $this->send($this->isHidden() ? null : $row->{$this->name});
    }

    /**
     * Whether it writes something else than a column of the row, once the row is there.
     */
    public function isAfter(): bool
    {
        return false;
    }

    public function isHidden(): bool
    {
        return $this->column?->hidden === true;
    }

    /**
     * What the person wrote, after clean().
     */
    public function cleaned(mixed $value, Given $given): mixed
    {
        return $this->isBlank($value) || $this->option('clean') === null
            ? $value
            : $this->value('clean', $given->and('value', $value));
    }

    /**
     * Whether nothing was written or chosen.
     */
    public function isBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * Whether it may be left empty as far as the row goes, whatever required() says.
     */
    public function mayBeBlank(): bool
    {
        return $this->column === null || $this->column->nullable || $this->column->type === Field::STRING;
    }

    /**
     * What is wrong with a value that is not blank, in whole sentences, each under "", or in a repeater under the row
     * and the field in it: "0.sha1".
     *
     * @return array<string, list<string>>
     */
    public function problems(mixed $value, Checking $checking): array
    {
        $label = $this->heading($checking->given);
        $wrong = $this->wrong($value, $checking);
        foreach ($wrong === null ? $this->option('rules', []) : [] as $rule) {
            $wrong ??= $rule->check($this->typed($value));
        }
        return $wrong === null ? [] : ['' => ["{$label} {$wrong}."]];
    }

    /**
     * What is wrong with it for this kind of field, worded to follow its name.
     */
    protected function wrong(mixed $value, Checking $checking): ?string
    {
        return null;
    }

    /**
     * The value as the property holds it, or as an action is given it.
     */
    public function typed(mixed $value): mixed
    {
        return $value;
    }

    public function isRequired(Given $given): bool
    {
        return (bool) $this->value('required', $given, false);
    }

    /**
     * Runs what live() was given, if anything.
     */
    public function changed(Given $given): void
    {
        $live = $this->option('live');
        if ($live instanceof Call) {
            $live->with($given);
        }
    }

    /**
     * What it holds, in words short enough to stand in a sentence; null when there are none.
     *
     * @param mixed $value As the browser holds it.
     */
    public function inWords(mixed $value, Given $given): ?string
    {
        return is_string($value) && mb_strlen($value) <= 80 && !str_contains($value, "\n") ? $value : null;
    }

    /**
     * What the browser sent, as PHP holds it.
     *
     * @throws \InvalidArgumentException saying what the field takes.
     */
    abstract public function accept(mixed $sent): mixed;

    /**
     * What PHP holds, as the browser is sent it.
     *
     * @return string|bool|list<mixed>|null
     * @throws \LogicException for a value the field cannot hold.
     */
    abstract public function send(mixed $value): string|bool|array|null;

    /**
     * What this kind of field says beside the rest.
     *
     * @return array<string, mixed>
     */
    protected function describe(Given $given): array
    {
        return [];
    }

    /**
     * Refuses a property this field cannot write.
     */
    protected function check(Place $place, ?DescribedColumn $column): void {}

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        return (
            $option === 'clean'
                ? $place->giving($place->types, ['value'])->call($closure, "clean() of {$this->named()}", ['value'])
                : parent::call($option, $closure, $place)
        );
    }

    protected function belongs(): string
    {
        return 'it edits a value, for a form. A table or an infolist shows one, with Text.';
    }

    protected function cannotHold(mixed $value): \LogicException
    {
        return new \LogicException("{$this->named()} cannot hold a " . get_debug_type($value) . '.');
    }
}
