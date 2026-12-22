<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A date and a time, in the panel's time zone, deck.zone, which the field
 * names, since the browser may be in another. What is written is kept in the
 * application's own.
 */
class DateTimePicker extends Input
{
    /**
     * As a browser's own field for a date and time writes one.
     */
    protected const string FORM = 'Y-m-d\TH:i';

    private ?\DateTimeZone $zone = null;

    public function is(): string
    {
        return 'date-time';
    }

    /**
     * The zone it is written in, in place of the panel's: "Europe/Paris".
     */
    public function zone(string $zone): static
    {
        return $this->with('zone', new \DateTimeZone($zone));
    }

    public function accept(mixed $sent): ?\DateTimeImmutable
    {
        if ($sent === null || $sent === '') {
            return null;
        }
        $date = is_string($sent)
            ? \DateTimeImmutable::createFromFormat('!' . static::FORM, $sent, $this->clock())
            : false;
        // A day the calendar does not have, 30 February, is read as another one.
        return $date !== false && $date->format(static::FORM) === $sent
            ? $date->setTimezone(self::own())
            : throw new \InvalidArgumentException(
                'takes a ' . $this->kind() . ', such as '
                    . new \DateTimeImmutable('2026-01-31 12:00')->format(static::FORM),
            );
    }

    public function send(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)
                ->setTimezone($this->clock())
                ->format(static::FORM),
            default => throw $this->cannotHold($value),
        };
    }

    /**
     * What it takes, in words.
     */
    protected function kind(): string
    {
        return 'date and time';
    }

    protected function describe(Given $given): array
    {
        return ['zone' => $this->clock()->getName()];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($column !== null && $column->type !== Field::DATE) {
            throw $place->mistake("{$this->named()} is for a date, and the property is {$column->type}.");
        }
        $this->zone = $this->option('zone') ?? $place->zone();
    }

    /**
     * Whose clock it is written by.
     */
    protected function clock(): \DateTimeZone
    {
        return $this->zone ?? self::own();
    }

    protected static function own(): \DateTimeZone
    {
        return new \DateTimeZone(date_default_timezone_get());
    }
}
