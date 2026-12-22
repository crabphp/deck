<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Call;
use Crab\Deck\Form\State;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;

/**
 * Something chosen of what is offered. A property that is an enum offers its
 * cases; any other says what it offers, by label or as a plain list.
 */
abstract class Choice extends Input
{
    /**
     * @var list<array{value: string, label: string}> The property's enum's, when nothing else is said.
     */
    private array $cases = [];

    /**
     * @param array<string|int, string>|\Closure $options
     */
    public function options(array|\Closure $options): static
    {
        return $this->with('options', $options);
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
     * What of these values it offers.
     *
     * @param list<string> $values
     * @return list<string>
     */
    public function offersOf(array $values, Given $given): array
    {
        return (
            $values === [] ? [] : array_values(array_intersect($values, array_column($this->offered($given), 'value')))
        );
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

    public function inWords(mixed $value, Given $given): ?string
    {
        $chosen = array_filter((array) $value, static fn(mixed $one): bool => $one !== '');
        $labels = array_column($this->offered($given), 'label', 'value');
        $words = implode(', ', array_map(static fn(mixed $one): string => $labels[$one] ?? (string) $one, $chosen));
        return parent::inWords($words, $given);
    }

    public function accept(mixed $sent): mixed
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        return is_string($sent) && mb_check_encoding($sent, 'UTF-8')
            ? $sent
            : throw new \InvalidArgumentException('takes one of its options');
    }

    public function send(mixed $value): string|array
    {
        return match (true) {
            $value === null => '',
            $value instanceof \BackedEnum => (string) $value->value,
            is_string($value), is_int($value) => (string) $value,
            default => throw $this->cannotHold($value),
        };
    }

    public function typed(mixed $value): mixed
    {
        if ($value === null || $this->column === null) {
            return $value;
        }
        $enum = $this->column->enum;
        return match (true) {
            $enum !== null => array_find(
                $enum::cases(),
                static fn(\BackedEnum $case): bool => (string) $case->value === $value,
            ),
            $this->column->type === Field::INT => (int) $value,
            $this->column->type === Field::FLOAT => (float) $value,
            $this->column->type === Field::BOOL => (bool) $value,
            default => $value,
        };
    }

    public function mayBeBlank(): bool
    {
        // An empty text is one of the choices only when it is offered, and nobody can choose it.
        return $this->column === null || $this->column->nullable;
    }

    protected function wrong(mixed $value, Checking $checking): ?string
    {
        $values = is_array($value) ? $value : [$value];
        $offered = $this->offersOf($values, $checking->given);
        return match (true) {
            count($offered) === count($values) => null,
            is_array($value) => 'has something that is not offered now',
            default => 'is not one of the choices there are now',
        };
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($this->option('options') !== null) {
            return;
        }
        $enum = $column?->enum;
        if ($enum === null) {
            throw $place->mistake("{$this->named()} offers nothing; say what with options().");
        }
        $this->cases = array_map(static fn(\BackedEnum $case): array => [
            'value' => (string) $case->value,
            'label' => Words::ofCase($case),
        ], array_values($enum::cases()));
    }
}
