<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * Text shown as it is, in a block of its own that scrolls: JSON, a log, a
 * command. An array is written as JSON, one value to a line.
 */
class Code extends Show
{
    private bool $json = false;

    public function is(): string
    {
        return 'code';
    }

    public function copyable(bool|\Closure $copyable = true): static
    {
        return $this->with('copyable', $copyable);
    }

    protected function check(Place $place, DescribedColumn $column): void
    {
        $this->json = $column->json && $this->option('format') === null;
    }

    protected function write(mixed $value, Given $given): array
    {
        $json = $this->json || is_array($value) && $this->option('format') === null;
        $text = $json ? Words::json($value, JSON_PRETTY_PRINT) : $this->text($value, $given);
        return self::said([
            'text' => $text,
            'code' => $json ? 'json' : 'text',
            'copy' => (bool) $this->value('copyable', $given, false) ? $text : null,
        ]);
    }
}
