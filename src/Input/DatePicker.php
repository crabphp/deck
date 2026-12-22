<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Given;

/**
 * A day, without a time.
 */
class DatePicker extends DateTimePicker
{
    protected const string FORM = 'Y-m-d';

    public function is(): string
    {
        return 'date';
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
