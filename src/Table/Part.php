<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Address;

/**
 * What a page loads later, when it comes into view: the page has its place
 * and its title, and the browser asks for the rest by that place. The place
 * is looked up again in what is described, for this person and this row, so
 * none can be made up.
 */
abstract class Part extends Block
{
    private const int SOONEST = 5;

    /**
     * What closures are not given the report for: they are asked as the page itself is drawn, which must not wait for it.
     */
    private const array BEFORE = ['visible', 'label', 'report', 'more'];

    /**
     * What it is called, where that depends on the person, the row or the page's filters.
     */
    public function label(string|\Closure $label): static
    {
        return $this->with('label', $label);
    }

    /**
     * A sentence or two under its title: what is counted, and since when.
     */
    public function text(string|\Closure $text): static
    {
        return $this->with('text', $text);
    }

    /**
     * What all of it is made of, asked for once and given to its closures as $report:
     *
     *     Stats::make('Money', fn (array $report): array => [Stat::make('New', $report['new'])])
     *         ->text(fn (array $report): string => "Since {$report['since']}")
     *         ->report(fn (Data $filters, GrowthReport $growth): array => $growth->money($filters->window))
     *
     * Each part of a page is a request of its own, so what several share is kept in the application's cache.
     */
    public function report(\Closure $report): static
    {
        return $this->with('report', $report);
    }

    /**
     * As wide as the page, where others stand beside one another.
     */
    public function wide(bool $wide = true): static
    {
        return $this->with('wide', $wide);
    }

    /**
     * What a link to it names: "#money" on this page, and Growth::to('money') from another.
     */
    public function anchor(string $anchor): static
    {
        return $this->with('anchor', $anchor);
    }

    /**
     * Asks for it again after so many seconds, while someone looks at it. A page that is only left open does not keep
     * its person signed in by it.
     */
    public function every(int $seconds): static
    {
        return $this->with('every', $seconds);
    }

    /**
     * About how high it is, in pixels, so that nothing moves when it comes. Of a chart it is how high it is drawn.
     */
    public function height(int $pixels): static
    {
        return $this->with('height', $pixels);
    }

    /**
     * How many twelfths of the page's width it takes, where there is room for several beside one another: 5 and 7 stand in
     * one line.
     */
    public function span(int $twelfths): static
    {
        return $this->with('span', $twelfths);
    }

    /**
     * Where there is more of it, as a link at its head. The closure is given what those of its title are.
     */
    public function more(string|\Closure $link, string $label = 'Show all'): static
    {
        return $this->with('more', $link)->with('moreLabel', $label);
    }

    /**
     * @internal
     */
    public function anchored(): ?string
    {
        return $this->option('anchor');
    }

    public function prepare(Place $place): static
    {
        $anchor = $this->option('anchor');
        if ($anchor !== null && preg_match('/^[a-z][a-z0-9_-]*$/iD', $anchor) !== 1) {
            throw $place->mistake(
                "{$this->named()} has the anchor \"{$anchor}\"; one is of letters, digits and dashes, and begins with a letter.",
            );
        }
        if ($this->option('every', self::SOONEST) < self::SOONEST) {
            throw $place->mistake(
                "{$this->named()} asks again every {$this->option('every')} seconds; "
                . self::SOONEST
                . ' is the least.',
            );
        }
        $span = $this->option('span');
        if ($span !== null && ($span < 1 || $span > 12)) {
            throw $place->mistake("{$this->named()} has span({$span}); the page is 12 wide.");
        }
        if ($this->option('height', 1) < 1) {
            throw $place->mistake("{$this->named()} has a height() below 1.");
        }
        return parent::prepare($place);
    }

    public function title(Given $given): string
    {
        return (string) $this->value('label', $given, $this->called());
    }

    /**
     * What is in it.
     *
     * @return array<string, mixed>
     */
    public function answer(Given $given, Asked $asked): array
    {
        $report = $this->option('report');
        return $this->made($report === null ? $given : $given->and('report', $this->value('report', $given)), $asked);
    }

    public function draw(Given $given): ?array
    {
        return (
            $this->shown($given)
                ? [
                    'is' => $this->is(),
                    'id' => $this->id(),
                    'title' => $this->title($given),
                    ...self::said([
                        'wide' => $this->option('wide'),
                        'anchor' => $this->option('anchor'),
                        'every' => $this->option('every'),
                        'height' => $this->option('height'),
                        'span' => $this->option('span'),
                        'more' => $this->drawMore($given),
                    ]),
                ]
                : null
        );
    }

    /**
     * @return array{label: string, link: string}|null
     */
    private function drawMore(Given $given): ?array
    {
        $to = $this->value('more', $given);
        $link = $to === null ? null : Address::ofLink((string) $to);
        return $link === null ? null : ['label' => $this->option('moreLabel'), 'link' => $link];
    }

    /**
     * Its title when label() says none.
     */
    abstract protected function called(): string;

    /**
     * @param Given $given With the report, when it has one.
     * @return array<string, mixed>
     */
    abstract protected function made(Given $given, Asked $asked): array;

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        $names = $this->option('report') === null || in_array($option, self::BEFORE, true) ? [] : ['report'];
        return $place->call($closure, "{$option}() of {$this->named()}", [...$place->names, ...$names]);
    }

    /**
     * Refuses what only a list is asked.
     */
    protected function takesNoList(Asked $asked): void
    {
        if ($asked->search !== '' || $asked->sort !== null || $asked->after !== null) {
            throw new Refused('This is neither searched nor sorted.');
        }
    }
}
