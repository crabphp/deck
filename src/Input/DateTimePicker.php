<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A date and a time, in the application's own time zone, which the field
 * names, since the browser may be in another.
 */
class DateTimePicker extends Input
{
    /**
     * As a browser's own field for a date and time writes one.
     */
    private const string FORM = '!Y-m-d\TH:i';

    public function is(): string
    {
        return 'date-time';
    }

    public function accept(mixed $sent): ?\DateTimeImmutable
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        $date = is_string($sent) ? \DateTimeImmutable::createFromFormat(self::FORM, $sent) : false;
        // A day the calendar does not have, 30 February, is read as another one.
        return $date !== false && $date->format('Y-m-d\TH:i') === $sent
            ? $date
            : throw new \InvalidArgumentException('takes a date and time, such as 2026-01-31T12:00');
    }

    public function send(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format('Y-m-d\TH:i'),
            default => throw $this->cannotHold($value),
        };
    }

    protected function describe(Given $given): array
    {
        return ['zone' => date_default_timezone_get()];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($column !== null && $column->type !== Field::DATE) {
            throw $place->mistake("{$this->named()} is for a date, and the property is {$column->type}.");
        }
    }
}
