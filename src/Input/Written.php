<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Validation\Pattern;

/**
 * A field someone writes in.
 */
abstract class Written extends Input
{
    /**
     * An example, shown while the field is empty.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    /**
     * The fewest characters it takes; the smallest number, for one of numbers.
     */
    public function min(int $min): static
    {
        return $this->with('min', $min);
    }

    /**
     * The most characters it takes; the largest number, for one of numbers.
     */
    public function max(int $max): static
    {
        return $this->with('max', $max);
    }

    /**
     * A regular expression without delimiters: regex('^[a-z0-9-]+$', 'takes small letters, digits and dashes').
     *
     * @param string $message What is wrong, worded to follow the field's name.
     */
    public function regex(string $pattern, string $message = 'is not written as it should be'): static
    {
        return $this->rules(new Pattern($pattern, $message));
    }

    /**
     * Refuses what another row of the model has already.
     */
    public function unique(bool $unique = true): static
    {
        return $this->with('unique', $unique);
    }

    public function isUnique(): bool
    {
        return $this->option('unique', false) === true;
    }

    /**
     * Spaces and empty lines alone say nothing.
     */
    public function isBlank(mixed $value): bool
    {
        return parent::isBlank($value) || is_string($value) && preg_match('/^[\s\x{200B}\x{FEFF}]+$/uD', $value) === 1;
    }

    public function accept(mixed $sent): ?string
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        return is_string($sent) && mb_check_encoding($sent, 'UTF-8')
            ? $sent
            : throw new \InvalidArgumentException('takes text');
    }

    public function send(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_scalar($value) && !is_bool($value), $value instanceof \Stringable => (string) $value,
            default => throw $this->cannotHold($value),
        };
    }

    public function typed(mixed $value): string|int|float|null
    {
        if ($value === null || $value === '') {
            // A property that cannot be null and may be empty holds an empty text.
            return $this->column === null || $this->column->nullable ? null : '';
        }
        return match (true) {
            !$this->isNumber() => (string) $value,
            $this->isWhole($value) => (int) $value,
            default => (float) $value,
        };
    }

    protected function wrong(mixed $value, Checking $checking): ?string
    {
        [$min, $max] = [$this->option('min'), $this->option('max')];
        if ($this->isNumber()) {
            $whole = $this->column?->type === Field::INT;
            return match (true) {
                $whole && !$this->isWhole($value) => 'must be a whole number',
                !is_numeric($value) || !is_finite((float) $value) => 'must be a number',
                $min !== null && $value < $min => "must be at least {$min}",
                $max !== null && $value > $max => "must be at most {$max}",
                default => $this->taken($value, $checking),
            };
        }
        $length = mb_strlen((string) $value);
        return match (true) {
            $min !== null && $length < $min => "must have at least {$min} character" . ($min === 1 ? '' : 's'),
            $max !== null && $length > $max => "must have at most {$max} character" . ($max === 1 ? '' : 's'),
            default => $this->taken($value, $checking),
        };
    }

    protected function describe(Given $given): array
    {
        return [
            'placeholder' => $this->value('placeholder', $given),
            'max' => $this->isNumber() ? null : $this->option('max'),
        ];
    }

    protected function isNumber(): bool
    {
        return in_array($this->column?->type, [Field::INT, Field::FLOAT], true);
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if (
            $column !== null
            && !in_array($column->type, [Field::STRING, Field::INT, Field::FLOAT, Field::MIXED], true)
        ) {
            throw $place->mistake("{$this->named()} is for text or a number, and the property is {$column->type}.");
        }
        if ($this->isUnique() && $column === null) {
            throw $place->mistake("{$this->named()} is unique(), and writes no property of a model to be so among.");
        }
    }

    private function isWhole(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }

    /**
     * Asked of all rows there are, also those the resource does not show: the database would refuse it all the same.
     */
    private function taken(mixed $value, Checking $checking): ?string
    {
        if (!$this->isUnique() || $this->model === null || $this->column === null) {
            return null;
        }
        $query = $this->model::query()->where($this->column->column, $this->typed($value));
        $key = Description::of($this->model)->key;
        $besides = $checking->row === null || $key === null ? $checking->besides : [$checking->row->{$key->name}];
        if ($besides !== [] && $key !== null) {
            $query->whereNotIn($key->column, $besides);
        }
        return $query->exists() ? 'is taken already' : null;
    }
}
