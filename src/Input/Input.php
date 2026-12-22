<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Form\State;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;

/**
 * What edits one value in a form. It names the property it writes. What the
 * browser sends for it is read by accept(), and refused when it is not what
 * the input gives.
 */
abstract class Input extends Block
{
    final public function __construct(
        public readonly string $name,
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
        $column = null;
        if ($place->model !== null) {
            $column = $place->model->columns[$this->name] ?? throw $place->mistake(
                "{$this->named()}: {$place->model->model} has no \"{$this->name}\" to write; it has "
                . implode(', ', array_keys($place->model->columns))
                . '.',
            );
        }
        $copy->check($place, $column);
        return $copy;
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
            'label' => (string) $this->value('label', $given, Words::label($this->name)),
            ...self::said([
                'help' => $this->value('help', $given),
                'live' => $this->isLive(),
                ...$this->describe($given),
            ]),
        ];
    }

    /**
     * What a new form starts with, as the browser holds it.
     */
    public function start(Given $given): string|bool|null
    {
        return $this->send($this->value('default', $given));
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
     * What the browser sent, as PHP holds it.
     *
     * @throws \InvalidArgumentException saying what the field takes.
     */
    abstract public function accept(mixed $sent): mixed;

    /**
     * What PHP holds, as the browser is sent it.
     *
     * @throws \LogicException for a value the field cannot hold.
     */
    abstract public function send(mixed $value): string|bool|null;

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

    protected function belongs(): string
    {
        return 'it edits a value, for a form. A table or an infolist shows one, with Text.';
    }

    protected function cannotHold(mixed $value): \LogicException
    {
        return new \LogicException("{$this->named()} cannot hold a " . get_debug_type($value) . '.');
    }
}
