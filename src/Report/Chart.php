<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Deck\Call;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Words;
use Crab\Deck\Table\Asked;
use Crab\Deck\Table\Filter;
use Crab\Deck\Table\Filters;
use Crab\Deck\Table\Part;
use Crab\Validation\Data;

/**
 * Numbers as a line or as bars:
 *
 *     Chart::line('MRR', fn (Data $filters, GrowthReport $growth): array => $growth->mrr($filters->window))->unit('USD')
 *     Chart::bar('Players', fn (Data $filters, Players $players): array => $players->byDay((int) $filters->days))
 *         ->filters(SelectFilter::make('days')->options(['14' => 'Last 14 days', '30' => 'Last 30 days'])->default('30'))
 *
 * The closure gives a value by each label, ['1 Dec' => 12, '2 Dec' => 15],
 * or several series on the same labels:
 *
 *     ['labels' => ['1 Dec', '2 Dec'], 'series' => ['New' => [12, 15], 'Lost' => [3, null]]]
 *
 * Null is where there is no value, which is not nothing. An empty array is a chart with nothing to draw.
 */
final class Chart extends Part
{
    /**
     * @var list<Filter>
     */
    private array $own = [];
    private ?Filters $filters = null;

    private function __construct(
        private readonly string $kind,
        private readonly string $title,
    ) {}

    public static function line(string $title, \Closure $values): self
    {
        return new self('line', $title)->with('values', $values);
    }

    public static function bar(string $title, \Closure $values): self
    {
        return new self('bar', $title)->with('values', $values);
    }

    public function is(): string
    {
        return 'chart';
    }

    /**
     * What is counted: "%", "hours", or a currency's code, "USD", which writes each value as money.
     *
     * @param string|null $one What a single one is called: unit('hours', 'hour').
     */
    public function unit(string|\Closure $unit, ?string $one = null): self
    {
        return $this->with('unit', $unit)->with('one', $one);
    }

    /**
     * How each value is written where it is read, in place of its number and unit. The closure is given it as $value.
     */
    public function format(\Closure $format): self
    {
        return $this->with('format', $format);
    }

    /**
     * The values are bytes, and are drawn and written in the unit that suits the largest.
     */
    public function fileSize(): self
    {
        return $this->with('fileSize', true);
    }

    /**
     * Where the axis begins, when that is not to be told by the values.
     */
    public function min(int|float $min): self
    {
        return $this->with('min', $min);
    }

    public function max(int|float $max): self
    {
        return $this->with('max', $max);
    }

    /**
     * Puts the series on one another, for parts of one whole. Values below nothing are stacked downwards.
     */
    public function stacked(bool $stacked = true): self
    {
        return $this->with('stacked', $stacked);
    }

    /**
     * Colours for series that mean something by theirs, by their names: ['Lost' => 'red']. The others are given one each.
     *
     * @param array<string, Color|string> $colors
     */
    public function colors(array $colors): self
    {
        return $this->with('colors', $colors);
    }

    /**
     * Filters of its own, beside those of the page. The closures are given both in one Data.
     */
    public function filters(Filter ...$filters): self
    {
        $copy = clone $this;
        $copy->own = array_values($filters);
        return $copy;
    }

    /**
     * What is said when there is nothing to draw.
     */
    public function empty(string|\Closure $words): self
    {
        return $this->with('empty', $words);
    }

    public function named(): string
    {
        return "Chart \"{$this->title}\"";
    }

    public function prepare(Place $place): static
    {
        if ($this->title === '') {
            throw $place->mistake(
                'a Chart has no title, and whoever cannot see it would not know what it is; give it one.',
            );
        }
        $ways = array_filter(['unit', 'format', 'fileSize'], fn(string $way): bool => $this->option($way) !== null);
        if (isset($ways[2]) && count($ways) > 1) {
            throw $place->mistake("{$this->named()} is of fileSize(), which has its own unit and words; keep one.");
        }
        [$min, $max] = [$this->option('min'), $this->option('max')];
        if ($min !== null && $max !== null && $min >= $max) {
            throw $place->mistake("{$this->named()} goes from {$min} to {$max}; max() is above min().");
        }
        foreach ($this->option('colors', []) as $color) {
            try {
                Color::named($color);
            } catch (\LogicException $error) {
                throw $place->mistake("colors() of {$this->named()}: {$error->getMessage()}");
            }
        }
        $copy = parent::prepare($place);
        $copy->filters = Filters::prepare(
            $this->own,
            $place->in("{$place->in}, {$this->named()}")->narrowing($place->types),
        );
        $both = array_intersect($copy->filters->names(), $place->filters);
        if ($both !== []) {
            throw $place->mistake(
                "{$this->named()} and the page both have a filter \""
                . reset($both)
                . '", and its closures are given both together; name one otherwise.',
            );
        }
        return $copy;
    }

    protected function called(): string
    {
        return $this->title;
    }

    public function answer(Given $given, Asked $asked): array
    {
        $this->takesNoList($asked);
        $filters = $this->filters ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
        $chosen = $filters->chosen($asked->filters, $given);
        // Drawn with what the page gives, as their closures were prepared, and before the chart's own values are among it.
        $drawn = Filters::draw($chosen, $given);
        $page = $given->hasTyped(Data::class) ? $given->typed(Data::class) : null;
        $with = $this->own === [] ? $given : $given->with($filters->data($chosen, $page));
        return [...parent::answer($with, $asked), ...self::said(['filters' => $drawn === [] ? null : $drawn])];
    }

    protected function made(Given $given, Asked $asked): array
    {
        [$labels, $series] = $this->read($this->value('values', $given));
        $unit = $this->value('unit', $given);
        $by = 1;
        if ($this->option('fileSize') !== null) {
            $sizes = array_map(
                abs(...),
                array_filter(
                    array_merge(...array_values($series)),
                    static fn(int|float|null $value): bool => $value !== null,
                ),
            );
            [$by, $unit] = Words::sizeOf($sizes === [] ? 0 : max($sizes));
        }
        $colors = $this->option('colors', []);
        $drawn = [];
        foreach ($series as $name => $values) {
            $color = $colors[$name] ?? null;
            $drawn[] = [
                'name' => (string) $name,
                'values' => array_map(static fn(int|float|null $value): int|float|null => match (true) {
                    $value === null => null,
                    $by === 1 => $value,
                    default => round($value / $by, 4),
                }, $values),
                'shown' => array_map(fn(int|float|null $value): ?string => $value === null
                    ? null
                    : $this->written($value, $unit, $given), $values),
                ...self::said(['color' => $color === null ? null : Color::named($color)->value]),
            ];
        }
        [$min, $max] = [$this->option('min'), $this->option('max')];
        return [
            'title' => $this->title($given),
            ...self::said(['text' => $this->value('text', $given)]),
            'is' => $this->kind,
            'labels' => $labels,
            'series' => $drawn,
            ...self::said([
                'unit' => $unit === null || $unit === '' ? null : (string) $unit,
                'min' => $min === null ? null : $min / $by,
                'max' => $max === null ? null : $max / $by,
                'stacked' => $this->option('stacked'),
                'empty' => $this->value('empty', $given),
            ]),
        ];
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        // What the page itself is drawn with knows nothing yet of the chart's own filters.
        $own =
            $this->own !== []
            && !in_array($option, ['visible', 'label'], true)
            && !in_array(Data::class, $place->types, true);
        $at = $own ? $place->giving([...$place->types, Data::class], $place->names) : $place;
        return (
            $option === 'format'
                ? $at->call($closure, "format() of {$this->named()}", ['value'])
                : parent::call($option, $closure, $at)
        );
    }

    protected function belongs(): string
    {
        return 'it is a chart, for a page or an infolist.';
    }

    private function written(int|float $value, mixed $unit, Given $given): string
    {
        return match (true) {
            $this->option('fileSize') !== null => Words::fileSize($value),
            $this->option('format') !== null => (string) $this->value('format', $given->and('value', $value)),
            default => Words::amount($value, $unit === null ? null : (string) $unit, $this->option('one')),
        };
    }

    /**
     * What the closure gave, as labels and series.
     *
     * @return array{list<string>, array<array-key, list<int|float|null>>}
     */
    private function read(mixed $made): array
    {
        if (!is_array($made)) {
            throw new \LogicException(
                "{$this->named()} gives a " . get_debug_type($made) . ', not an array of values.',
            );
        }
        $several = is_array($made['series'] ?? null) && is_array($made['labels'] ?? null);
        $labels = array_map(strval(...), $several ? array_values($made['labels']) : array_keys($made));
        $series = $several ? $made['series'] : [$this->title => $made];
        $read = [];
        foreach ($series as $name => $values) {
            if (!is_array($values)) {
                throw new \LogicException("{$this->named()}: the series \"{$name}\" is no list of values.");
            }
            if (count($values) !== count($labels)) {
                throw new \LogicException(
                    "{$this->named()}: the series \"{$name}\" has "
                    . count($values)
                    . ' values, and there are '
                    . count($labels)
                    . ' labels.',
                );
            }
            $read[$name] = array_map(fn(mixed $value): int|float|null => $this->number($value), array_values($values));
        }
        return $labels === [] || $read === [] ? [[], []] : [$labels, $read];
    }

    /**
     * A database gives sums as text, whose every digit counts.
     */
    private function number(mixed $value): int|float|null
    {
        $number = is_string($value) && is_numeric($value) ? $value + 0 : $value;
        if ($number === null || is_int($number) || is_float($number) && is_finite($number)) {
            return $number;
        }
        throw new \LogicException(
            "{$this->named()} has a "
            . get_debug_type($value)
            . " among its values that is no number; give values by their labels, or ['labels' => [...], 'series' => ['Name' => [...]]].",
        );
    }
}
