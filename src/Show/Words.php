<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Database\Field;
use Crab\Tide\DescribedColumn;

/**
 * How a value is written when nobody says otherwise: by its type.
 *
 * @internal
 */
final class Words
{
    /**
     * A property's name as a label: "created_at" as "Created at", "author.name" as "Author name".
     */
    public static function label(string $name): string
    {
        $words = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $name);
        return self::first(mb_strtolower(trim((string) preg_replace('/[\s._-]+/', ' ', $words))));
    }

    /**
     * @throws \LogicException for a value that has no words of its own.
     */
    public static function of(mixed $value, DescribedColumn $column): string
    {
        return match (true) {
            is_bool($value) => $value ? 'Yes' : 'No',
            // An id is a name, not an amount: 12345, never 12,345.
            is_int($value) => $column->type === Field::INT && preg_match('/(^|_)id$/', $column->name) === 1
                ? (string) $value
                : number_format($value),
            is_float($value) => self::decimal($value),
            is_string($value) => $value,
            $value instanceof \BackedEnum => self::ofCase($value),
            $value instanceof \DateTimeInterface => $value->format('j M Y, H:i'),
            is_array($value) => self::json($value),
            $value instanceof \Stringable => (string) $value,
            default => throw new \LogicException(
                "\"{$column->name}\" holds a "
                . get_debug_type($value)
                . ', which has no words of its own; say how it is written with format().',
            ),
        };
    }

    /**
     * An enum's own label() where it has one, and its case's name where it does not.
     */
    public static function ofCase(\BackedEnum $case): string
    {
        return method_exists($case, 'label') ? (string) $case->label() : self::label($case->name);
    }

    public static function json(mixed $value, int $flags = 0): string
    {
        return json_encode($value, $flags | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function fileSize(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $unit = 0;
        while (abs($bytes) >= 1024 && $unit < (count($units) - 1)) {
            $bytes /= 1024;
            $unit++;
        }
        return number_format($bytes, $unit === 0 || abs($bytes) >= 100 ? 0 : 1) . ' ' . $units[$unit];
    }

    /**
     * How long ago, or how long until, in one unit: "3 hours ago", "in 2 days".
     */
    public static function since(\DateTimeInterface $date, \DateTimeInterface $now): string
    {
        $seconds = $now->getTimestamp() - $date->getTimestamp();
        $size = abs($seconds);
        if ($size < 45) {
            return 'just now';
        }
        foreach ([
            'year' => 31_557_600,
            'month' => 2_629_800,
            'day' => 86_400,
            'hour' => 3_600,
            'minute' => 60,
        ] as $unit => $length) {
            // Not before there is a whole one, but for the last seconds before a minute.
            if ($size < $length && $unit !== 'minute') {
                continue;
            }
            $count = max(1, intdiv($size, $length));
            $words = "{$count} {$unit}" . ($count === 1 ? '' : 's');
            return $seconds > 0 ? "{$words} ago" : "in {$words}";
        }
        return 'just now';
    }

    private static function decimal(float $value): string
    {
        $text = number_format($value, 2);
        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private static function first(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
