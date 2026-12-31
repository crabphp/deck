<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Deck\Call;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Address;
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

    /**
     * One bar for each label, the names beside them, for what is compared rather than followed: the most first, as they are
     * given. link() makes each lead somewhere.
     */
    public static function rank(string $title, \Closure $values): self
    {
        return new self('rank', $title)->with('values', $values);
    }

    /**
     * What part of one whole each label is, as one bar of them all.
     */
    public static function share(string $title, \Closure $values): self
    {
        return new self('share', $title)->with('values', $values);
    }

    /**
     * Boxes that are the darker the more: a row for each series and a column for each label, such as the days of a week by
     * their hours.
     */
    public static function heat(string $title, \Closure $values): self
    {
        return new self('heat', $title)->with('values', $values);
    }

    public function is(): string
    {
        return 'chart';
    }

    /**
     * Where each bar of a rank() leads, as an address of the panel's or a whole one. The closure is given its $label, and
     * null leads nowhere:
     *
     *     ->link(fn (string $label): string => '/r/games?filter[system]=' . rawurlencode($label))
     */
    public function link(\Closure $link): self
    {
        return $this->with('link', $link);
    }

    /**
     * Draws these series of a bar() as lines over the bars, by their names, to compare the bars with: what it was before.
     */
    public function lines(string ...$series): self
    {
        return $this->with('lines', array_values($series));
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
        foreach (['link' => 'rank', 'lines' => 'bar'] as $option => $kind) {
            if ($this->option($option) !== null && $this->kind !== $kind) {
                throw $place->mistake("{$this->named()} has {$option}(), which is for a Chart::{$kind}().");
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
        [$labels, $series] = self::read($this->value('values', $given), $this->title, $this->named());
        if (count($series) > 1 && ($this->kind === 'rank' || $this->kind === 'share')) {
            throw new \LogicException(
                "{$this->named()} has several series, and is of one; give a value by each label.",
            );
        }
        $unit = $this->value('unit', $given);
        $links = $this->option('link') === null ? null : array_map(function (string $label) use ($given): ?string {
                $link = $this->value('link', $given->and('label', $label));
                return $link === null ? null : Address::ofLink((string) $link);
            }, $labels);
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
                ...self::said([
                    'color' => $color === null ? null : Color::named($color)->value,
                    'line' => in_array((string) $name, $this->option('lines', []), true),
                ]),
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
                'links' => $links,
            ]),
        ];
    }

    /**
     * A chart whose values are there already, as a Stat has one.
     *
     * @internal
     * @param array<array-key, mixed> $values As the closure of a chart gives them.
     * @param array<string, mixed> $said "unit", "one", "text", "stacked", "colors", "lines" and "fileSize".
     * @return array<string, mixed>
     */
    public static function drawn(string $kind, string $title, array $values, array $said): array
    {
        $said = array_filter($said, static fn(mixed $one): bool => $one !== null);
        $chart = new self($kind, $title)->with('values', $values);
        foreach ($said as $option => $value) {
            $chart = $chart->with($option, $value);
        }
        return $chart->made(new Given(), new Asked());
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        // What the page itself is drawn with knows nothing yet of the chart's own filters.
        $own =
            $this->own !== []
            && !in_array($option, ['visible', 'label', 'more'], true)
            && !in_array(Data::class, $place->types, true);
        $at = $own ? $place->giving([...$place->types, Data::class], $place->names) : $place;
        return $option === 'format' || $option === 'link' ? $at->call($closure, "{$option}() of {$this->named()}", [
                $option === 'link' ? 'label' : 'value',
            ]) : parent::call($option, $closure, $at);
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
    private static function read(mixed $made, string $title, string $named): array
    {
        if (!is_array($made)) {
            throw new \LogicException("{$named} gives a " . get_debug_type($made) . ', not an array of values.');
        }
        $several = is_array($made['series'] ?? null) && is_array($made['labels'] ?? null);
        $labels = array_map(strval(...), $several ? array_values($made['labels']) : array_keys($made));
        $series = $several ? $made['series'] : [$title => $made];
        $read = [];
        foreach ($series as $name => $values) {
            if (!is_array($values)) {
                throw new \LogicException("{$named}: the series \"{$name}\" is no list of values.");
            }
            if (count($values) !== count($labels)) {
                throw new \LogicException(
                    "{$named}: the series \"{$name}\" has "
                    . count($values)
                    . ' values, and there are '
                    . count($labels)
                    . ' labels.',
                );
            }
            $read[$name] = array_map(static fn(mixed $value): int|float|null => self::number(
                $value,
                $named,
            ), array_values($values));
        }
        return $labels === [] || $read === [] ? [[], []] : [$labels, $read];
    }

    /**
     * A database gives sums as text, whose every digit counts.
     */
    private static function number(mixed $value, string $named): int|float|null
    {
        $number = is_string($value) && is_numeric($value) ? $value + 0 : $value;
        if ($number === null || is_int($number) || is_float($number) && is_finite($number)) {
            return $number;
        }
        throw new \LogicException(
            "{$named} has a "
            . get_debug_type($value)
            . " among its values that is no number; give values by their labels, or ['labels' => [...], 'series' => ['Name' => [...]]].",
        );
    }
}
