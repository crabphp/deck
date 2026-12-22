<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Call;
use Crab\Deck\Form\State;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;

/**
 * One of several values. A property that is an enum offers its cases; any
 * other says what it offers, by label or as a plain list:
 *
 *     Select::make('team')->options(['web' => 'Website', 'app' => 'Application'])
 *     Select::make('team')->options(fn (State $state): array => Teams::of($state->kind))
 */
class Select extends Input
{
    /**
     * @var list<array{value: string, label: string}> The property's enum's, when nothing else is said.
     */
    private array $cases = [];

    public function is(): string
    {
        return 'select';
    }

    /**
     * @param array<string|int, string>|\Closure $options
     */
    public function options(array|\Closure $options): static
    {
        return $this->with('options', $options);
    }

    /**
     * A choice not made, in words.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $enum = $place->model?->columns[$this->name]->enum ?? null;
        if ($this->option('options') !== null) {
            return $copy;
        }
        if ($enum === null) {
            throw $place->mistake("{$this->named()} offers nothing; say what with options().");
        }
        foreach ($enum::cases() as $case) {
            $copy->cases[] = ['value' => (string) $case->value, 'label' => Words::ofCase($case)];
        }
        return $copy;
    }

    /**
     * Whether what it offers depends on the rest of the form.
     */
    public function changing(): bool
    {
        $options = $this->option('options');
        return $options instanceof Call && $options->takes(State::class);
    }

    /**
     * What it offers now, in order.
     *
     * @return list<array{value: string, label: string}>
     */
    public function offered(Given $given): array
    {
        if ($this->option('options') === null) {
            return $this->cases;
        }
        return self::list((array) $this->value('options', $given, []));
    }

    /**
     * What options() was given, as the browser is sent it: ['draft', 'published']
     * is a list of values; anything else has a label for each value.
     *
     * @internal
     * @param array<string|int, mixed> $options
     * @return list<array{value: string, label: string}>
     */
    public static function list(array $options): array
    {
        $list = array_is_list($options);
        $offered = [];
        foreach ($options as $value => $label) {
            $offered[] = $list
                ? ['value' => (string) $label, 'label' => Words::label((string) $label)]
                : ['value' => (string) $value, 'label' => (string) $label];
        }
        return $offered;
    }

    public function accept(mixed $sent): ?string
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        return is_string($sent) ? $sent : throw new \InvalidArgumentException('takes one of its options');
    }

    public function send(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \BackedEnum => (string) $value->value,
            is_string($value), is_int($value) => (string) $value,
            default => throw $this->cannotHold($value),
        };
    }

    protected function describe(Given $given): array
    {
        return [
            'placeholder' => $this->value('placeholder', $given),
            'options' => $this->changing() ? null : $this->offered($given),
        ];
    }
}
