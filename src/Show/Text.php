<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Field;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A value in words: Text::make('plan')->badge(['pro' => 'amber']).
 *
 * One made ready for an application is a class of its own that extends it:
 *
 *     final class PlanBadge extends Text
 *     {
 *         public static function make(string $name = 'plan'): static
 *         {
 *             return parent::make($name)->badge(['pro' => 'amber']);
 *         }
 *     }
 */
class Text extends Show
{
    public function is(): string
    {
        return 'text';
    }

    /**
     * The value as a state, with a coloured mark: gray, or by a map of the
     * values, or as a closure says.
     *
     * @param Color|string|array<string|int, Color|string>|\Closure $color
     */
    public function badge(Color|string|array|\Closure $color = Color::Gray): static
    {
        return $this->with('badge', $color);
    }

    /**
     * @param Color|string|array<string|int, Color|string>|\Closure $color A colour, or one for each value.
     */
    public function color(Color|string|array|\Closure $color): static
    {
        return $this->with('color', $color);
    }

    /**
     * @param Mark|Sign|string|array<string|int, Mark|Sign|string>|\Closure $icon A mark before the value, or one for each value.
     */
    public function icon(Mark|Sign|string|array|\Closure $icon): static
    {
        return $this->with('icon', $icon);
    }

    /**
     * At most so many characters. The whole is shown to whoever points at it.
     */
    public function limit(int $limit): static
    {
        return $this->with('limit', $limit);
    }

    /**
     * For a code or a key, whose characters are read one by one.
     */
    public function mono(bool $mono = true): static
    {
        return $this->with('mono', $mono);
    }

    /**
     * For the value a page is about.
     */
    public function big(bool $big = true): static
    {
        return $this->with('big', $big);
    }

    public function copyable(bool|\Closure $copyable = true): static
    {
        return $this->with('copyable', $copyable);
    }

    public function link(string|\Closure $link): static
    {
        return $this->with('link', $link);
    }

    /**
     * A number of bytes as "1.4 MB".
     */
    public function fileSize(): static
    {
        return $this->with('fileSize', true);
    }

    /**
     * A date as "3 hours ago", with the date itself for whoever points at it.
     */
    public function since(): static
    {
        return $this->with('since', static fn(Clock $clock): \DateTimeImmutable => $clock->now());
    }

    /**
     * A date in the form given, which is that of PHP's date().
     */
    public function dateTime(string $format = 'j M Y, H:i'): static
    {
        return $this->with('dateTime', $format);
    }

    protected function check(Place $place, DescribedColumn $column): void
    {
        $ways = [];
        foreach ([
            'format' => null,
            // What is mixed is a computed value, or one of a row PHP made: only the value itself says what it is.
            'fileSize' => [Field::INT, Field::FLOAT, Field::MIXED],
            'since' => [Field::DATE, Field::MIXED],
            'dateTime' => [Field::DATE, Field::MIXED],
        ] as $way => $types) {
            if ($this->option($way) === null) {
                continue;
            }
            $ways[] = "{$way}()";
            if ($types !== null && !in_array($column->type, $types, true)) {
                throw $place->mistake(
                    "{$this->named()} has {$way}(), which is for "
                    . implode(' or ', array_diff($types, [Field::MIXED]))
                    . ", and the property is {$column->type}.",
                );
            }
        }
        if (count($ways) > 1) {
            throw $place->mistake(
                "{$this->named()} has " . implode(' and ', $ways) . ', and is written one way; keep one.',
            );
        }
        if ($this->option('limit', 1) < 1) {
            throw $place->mistake("{$this->named()} has a limit() below 1.");
        }
        if ($place->once !== null && $this->option('big', false) === true) {
            throw $place->mistake(
                "{$this->named()} is big(), which is for the value a page is about, not for a table.",
            );
        }
        $this->checkMap($place, $column, 'badge', Color::named(...));
        $this->checkMap($place, $column, 'color', Color::named(...));
        $this->checkMap($place, $column, 'icon', Mark::named(...));
    }

    protected function isAmount(array $values): bool
    {
        return $this->option('badge') === null && ($this->option('fileSize') !== null || parent::isAmount($values));
    }

    protected function describe(): array
    {
        return ['mono' => $this->option('mono'), 'big' => $this->option('big')];
    }

    protected function text(mixed $value, Given $given): string
    {
        $wrong = match (true) {
            $this->option('fileSize') !== null => is_int($value) || is_float($value)
                ? null
                : 'fileSize() takes a number',
            $this->option('since') !== null, $this->option('dateTime') !== null => $value instanceof \DateTimeInterface
                ? null
                : 'since() and dateTime() take a date',
            default => null,
        };
        if ($wrong !== null) {
            throw new \LogicException("{$this->named()}: {$wrong}, and was given a " . get_debug_type($value) . '.');
        }
        return match (true) {
            $this->option('fileSize') !== null => Words::fileSize($value),
            $this->option('since') !== null => Words::since($value, $this->value('since', $given)),
            $this->option('dateTime') !== null => $value->format($this->option('dateTime')),
            default => parent::text($value, $given),
        };
    }

    protected function write(mixed $value, Given $given): array
    {
        $whole = $this->text($value, $given);
        $limit = $this->option('limit');
        $badge = $this->option('badge') === null ? null : $this->choice('badge', $value, $given) ?? Color::Gray;
        $color = $this->choice('color', $value, $given);
        $icon = $this->choice('icon', $value, $given);
        return self::said([
            'text' =>
                $limit !== null && mb_strlen($whole) > $limit ? rtrim(mb_substr($whole, 0, $limit)) . '…' : $whole,
            'badge' => $badge === null ? null : Color::named($badge)->value,
            'color' => $color === null ? null : Color::named($color)->value,
            'icon' => $icon === null ? null : Mark::named($icon)->value,
            'link' => $this->address($given),
            'copy' => (bool) $this->value('copyable', $given, false) ? $whole : null,
        ]);
    }

    protected function tip(mixed $value, Given $given): ?string
    {
        $tip = parent::tip($value, $given);
        if ($tip !== null) {
            return $tip;
        }
        if ($this->option('since') !== null) {
            return $value->format('j M Y, H:i');
        }
        $limit = $this->option('limit');
        $whole = $limit === null ? '' : $this->text($value, $given);
        return $limit !== null && mb_strlen($whole) > $limit ? $whole : null;
    }
}
