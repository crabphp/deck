<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Given;

/**
 * A day, without a time, and so the same day in every time zone.
 */
class DatePicker extends DateTimePicker
{
    protected const string FORM = 'Y-m-d';

    public function is(): string
    {
        return 'date';
    }

    /**
     * Refused, as a day moved to another zone would be another day.
     */
    public function zone(string $zone): never
    {
        throw new \LogicException("{$this->named()} is a day, which is in no time zone; a DateTimePicker has one.");
    }

    protected function clock(): \DateTimeZone
    {
        return self::own();
    }

    protected function kind(): string
    {
        return 'date';
    }

    protected function describe(Given $given): array
    {
        return [];
    }
}
