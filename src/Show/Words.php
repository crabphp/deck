<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Tide\DescribedColumn;

/**
 * How a value is written when nobody says otherwise: by its type.
 *
 * @internal
 */
final class Words
{
    public const string DATE = 'j M Y, H:i';
    private const array SHORT = ['year' => 'yr', 'month' => 'mo', 'hour' => 'h', 'minute' => 'min'];
    private const array SIZES = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

    /**
     * Currencies that have no smaller coin.
     */
    private const array WHOLE = ['JPY', 'KRW', 'VND', 'CLP', 'ISK'];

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
    public static function of(mixed $value, DescribedColumn $column, ?\DateTimeZone $zone = null): string
    {
        return match (true) {
            is_bool($value) => $value ? 'Yes' : 'No',
            // An id is a name, not an amount: 12345, never 12,345.
            is_int($value) => preg_match('/(^|_)id$/', $column->name) === 1 ? (string) $value : number_format($value),
            is_float($value) => self::decimal($value),
            is_string($value) => $value,
            $value instanceof \BackedEnum => self::ofCase($value),
            $value instanceof \DateTimeInterface => self::date($value, $zone),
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
     * A date as the clock of a zone says it.
     */
    public static function date(
        \DateTimeInterface $date,
        ?\DateTimeZone $zone = null,
        string $format = self::DATE,
    ): string {
        return $zone === null
            ? $date->format($format)
            : \DateTimeImmutable::createFromInterface($date)->setTimezone($zone)->format($format);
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
        [$size, $unit] = self::sizeOf(abs($bytes));
        $number = $bytes / $size;
        return number_format($number, $size === 1 || abs($number) >= 100 ? 0 : 1) . " {$unit}";
    }

    /**
     * What sizes are counted in when the largest of them is this, and how many bytes that is.
     *
     * @return array{int, string}
     */
    public static function sizeOf(int|float $bytes): array
    {
        $size = 1;
        $unit = 0;
        while (($bytes / $size) >= 1024 && $unit < (count(self::SIZES) - 1)) {
            $size *= 1024;
            $unit++;
        }
        return [$size, self::SIZES[$unit]];
    }

    /**
     * A number with what it counts: "12.5%", "3 hours", "USD 1,204.50", "$1,204.50".
     *
     * @param string|null $one What a single one is called, where that is another word.
     */
    public static function amount(int|float $value, ?string $unit = null, ?string $one = null): string
    {
        $unit = $one !== null && abs($value) === 1 ? $one : $unit;
        if ($unit !== null && preg_match('/^[A-Z]{3}$/D', $unit) === 1) {
            return $unit . ' ' . number_format($value, in_array($unit, self::WHOLE, true) ? 0 : 2);
        }
        $number = is_int($value) ? number_format($value) : self::decimal($value);
        if ($unit !== null && preg_match('/^[$£€¥]$/uD', $unit) === 1) {
            $money = number_format(abs($value), $unit === '¥' || is_int($value) ? 0 : 2);
            return ($value < 0 ? '-' : '') . $unit . $money;
        }
        return match (true) {
            $unit === null, $unit === '' => $number,
            // A sign stands at the number, and a word apart from it.
            preg_match('/^\p{L}/u', $unit) !== 1 => $number . $unit,
            default => "{$number} {$unit}",
        };
    }

    /**
     * How long ago, or how long until, in one unit: "3 hours ago", "in 2 days", and in short "3 h ago".
     */
    public static function since(\DateTimeInterface $date, \DateTimeInterface $now, bool $short = false): string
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
            $words = $short && isset(self::SHORT[$unit])
                ? "{$count} " . self::SHORT[$unit]
                : "{$count} {$unit}" . ($count === 1 ? '' : 's');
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
