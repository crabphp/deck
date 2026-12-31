<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Deck\Color;
use Crab\Deck\Show\Address;
use Crab\Deck\Show\Icons;
use Crab\Deck\Show\Words;

/**
 * One number of a Stats, made by its closure for each request:
 *
 *     Stat::make('MRR', 1204.5)->unit('USD')->against($before, 'the 30 days before')->trend($days)
 *
 * A number is written as numbers are, and a text as it is. Null is what is not known, "—", and not nothing.
 */
final readonly class Stat
{
    private const string UNKNOWN = '—';

    /**
     * @param array<string, mixed> $said
     */
    private function __construct(
        private string $label,
        private int|float|string|null $value,
        private array $said = [],
    ) {}

    public static function make(string $label, int|float|string|null $value): self
    {
        return new self($label, $value);
    }

    /**
     * What is counted: "%", "hours", or a currency's code, "USD", which writes it as money.
     *
     * @param string|null $one What a single one is called: unit('hours', 'hour').
     */
    public function unit(string $unit, ?string $one = null): self
    {
        return $this->with('unit', $unit)->with('one', $one);
    }

    /**
     * A number of bytes as "1.4 MB".
     */
    public function fileSize(): self
    {
        return $this->with('fileSize', true);
    }

    /**
     * A few words under it.
     */
    public function text(?string $text): self
    {
        return $this->with('text', $text);
    }

    /**
     * Compares it with what it was: "+12.5% vs the 30 days before", with a mark, green when it is more and red when it is
     * less, or the other way with lessIsBetter(). text(), color() and mark() say otherwise.
     */
    public function against(int|float|null $before, string $when = 'before'): self
    {
        return $this->with('against', [$before, $when]);
    }

    public function color(Color|string $color): self
    {
        return $this->with('color', Color::named($color));
    }

    /**
     * @param string $mark The name of an icon of Hugeicons: "user-add-01".
     */
    public function mark(string $mark): self
    {
        return $this->with('mark', $mark);
    }

    /**
     * How it went lately, oldest first, as a small line without words.
     *
     * @param array<array-key, int|float> $values
     */
    public function trend(array $values): self
    {
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value) || !is_finite((float) $value)) {
                throw new \LogicException(
                    "The trend of \"{$this->label}\" has a " . get_debug_type($value) . ' in it that is no number.',
                );
            }
        }
        return $this->with('trend', array_values($values));
    }

    /**
     * Says of against() that less is better, such as of what players complain of: green is then for less.
     */
    public function lessIsBetter(): self
    {
        return $this->with('lessIsBetter', true);
    }

    /**
     * Drawn under the numbers when this one is chosen, and the first that has one at first. The values are what a Chart's
     * closure gives, and are written in the number's own unit:
     *
     *     Stat::make('New players', 360)->chart(['labels' => $weeks, 'series' => ['New' => $new, 'Before' => $before]])
     *
     * @param array<array-key, mixed> $values
     * @param string $as "bar" or "line".
     * @param string|null $text A sentence on what is drawn.
     * @param list<string> $lines The series that are lines over the bars.
     * @param array<string, Color|string> $colors
     */
    public function chart(
        array $values,
        string $as = 'bar',
        ?string $text = null,
        bool $stacked = false,
        array $lines = [],
        array $colors = [],
    ): self {
        if ($as !== 'bar' && $as !== 'line') {
            throw new \LogicException("The chart of \"{$this->label}\" is \"{$as}\"; say \"bar\" or \"line\".");
        }
        return $this->with('chart', [
            $as,
            $values,
            ['text' => $text, 'stacked' => $stacked ? true : null, 'lines' => $lines, 'colors' => $colors],
        ]);
    }

    /**
     * Where it leads: an address of the panel's, "#money" on this page, or a whole one.
     */
    public function link(string $link): self
    {
        return $this->with('link', $link);
    }

    /**
     * @internal
     * @return array<string, mixed>
     */
    public function draw(): array
    {
        $against = $this->comparison();
        $color = $this->said['color'] ?? $against['color'] ?? null;
        $mark = $this->said['mark'] ?? $against['mark'] ?? null;
        $trend = $this->said['trend'] ?? [];
        $said = [
            'text' => $this->said['text'] ?? $against['text'] ?? null,
            'color' => $color?->value,
            'mark' => $mark,
            // One point is no line.
            'trend' => count($trend) > 1 ? $trend : null,
            'link' => isset($this->said['link']) ? Address::ofLink($this->said['link']) : null,
            'chart' => $this->drawn(),
        ];
        return [
            'label' => $this->label,
            'value' => $this->written(),
            ...array_filter($said, static fn(mixed $one): bool => $one !== null && $one !== ''),
        ];
    }

    /**
     * @return array<string, mixed>|null A Chart.
     */
    private function drawn(): ?array
    {
        [$as, $values, $said] = $this->said['chart'] ?? [null, [], []];
        return $as === null ? null : Chart::drawn($as, $this->label, $values, [
                ...$said,
                'unit' => $this->said['unit'] ?? null,
                'one' => $this->said['one'] ?? null,
                'fileSize' => $this->said['fileSize'] ?? null,
            ]);
    }

    private function written(): string
    {
        return match (true) {
            $this->value === null, $this->value === '' => self::UNKNOWN,
            is_string($this->value) => $this->value,
            isset($this->said['fileSize']) => Words::fileSize($this->value),
            default => Words::amount($this->value, $this->said['unit'] ?? null, $this->said['one'] ?? null),
        };
    }

    /**
     * @return array{text?: string, color?: Color, mark?: string}
     */
    private function comparison(): array
    {
        if (!isset($this->said['against'])) {
            return [];
        }
        [$before, $when] = $this->said['against'];
        $value = $this->value;
        if (is_string($value)) {
            throw new \LogicException(
                "\"{$this->label}\" is compared with what it was, and is a text; give the number, and unit() for how it is written.",
            );
        }
        if ($value === null || $before === null || (float) $before === 0.0) {
            return ['text' => 'Nothing to compare with'];
        }
        $isLess = isset($this->said['lessIsBetter']);
        $change = round((($value - $before) / abs($before)) * 100, 1);
        return match (true) {
            $change > 0 => [
                'text' => '+' . Words::amount($change, '%') . " vs {$when}",
                'color' => $isLess ? Color::Red : Color::Green,
                'mark' => Icons::MORE,
            ],
            $change < 0 => [
                'text' => Words::amount($change, '%') . " vs {$when}",
                'color' => $isLess ? Color::Green : Color::Red,
                'mark' => Icons::LESS,
            ],
            default => ['text' => "The same as {$when}"],
        };
    }

    private function with(string $what, mixed $said): self
    {
        return new self($this->label, $this->value, [...$this->said, $what => $said]);
    }
}
