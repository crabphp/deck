<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;
use Crab\Validation\Email;
use Crab\Validation\Url;

/**
 * One line of text, or a number. What stands before and after it is left
 * off, as nobody means to write it.
 */
class TextInput extends Written
{
    private const string EMAIL = 'email';
    private const string URL = 'url';
    private const string NUMBER = 'number';

    public function is(): string
    {
        return 'text-input';
    }

    public function email(): static
    {
        return $this->rules(new Email())->with('type', self::EMAIL);
    }

    /**
     * An address on the web, http:// or https://.
     */
    public function url(): static
    {
        return $this->rules(new Url())->with('type', self::URL);
    }

    /**
     * A number. A property that is one makes the field so by itself.
     */
    public function numeric(): static
    {
        return $this->with('type', self::NUMBER);
    }

    public function cleaned(mixed $value, Given $given): mixed
    {
        $trimmed = is_string($value)
            ? preg_replace('/^[\s\x{200B}\x{FEFF}]+|[\s\x{200B}\x{FEFF}]+$/u', '', $value)
            : $value;
        return parent::cleaned($trimmed === '' ? null : $trimmed, $given);
    }

    protected function isNumber(): bool
    {
        return $this->option('type') === self::NUMBER || parent::isNumber();
    }

    protected function describe(Given $given): array
    {
        return [...parent::describe($given), 'type' => $this->isNumber() ? self::NUMBER : $this->option('type')];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        parent::check($place, $column);
        if ($this->isNumber() && in_array($this->option('type'), [self::EMAIL, self::URL], true)) {
            throw $place->mistake("{$this->named()} is {$this->option('type')}(), and the property is a number.");
        }
    }
}
