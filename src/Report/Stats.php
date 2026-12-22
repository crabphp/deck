<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Icons;
use Crab\Deck\Table\Asked;
use Crab\Deck\Table\Part;

/**
 * Some numbers beside one another:
 *
 *     Stats::make('Money', fn (Data $filters, GrowthReport $growth): array => [
 *         Stat::make('New Pro', $growth->bought($filters->window))->against($growth->boughtBefore($filters->window)),
 *         Stat::make('MRR', $growth->mrr())->unit('USD'),
 *     ])
 *
 * The closure is given the page's filters as Data, or the row of a row's
 * page, with the person and any service. It gives a list of Stats, or plain
 * values by what they are called.
 */
final class Stats extends Part
{
    private function __construct(
        private readonly string $title,
    ) {}

    /**
     * @param string $title May be empty, when the numbers say themselves what they are.
     */
    public static function make(string $title, \Closure $stats): self
    {
        return new self($title)->with('stats', $stats);
    }

    public function is(): string
    {
        return 'stats';
    }

    public function named(): string
    {
        return "Stats \"{$this->title}\"";
    }

    public function prepare(Place $place): static
    {
        // Those of a number that rose or fell, which only its closure will know.
        $place->icon(Icons::MORE);
        $place->icon(Icons::LESS);
        return parent::prepare($place);
    }

    protected function called(): string
    {
        return $this->title;
    }

    protected function made(Given $given, Asked $asked): array
    {
        $this->takesNoList($asked);
        if ($asked->filters !== []) {
            throw new Refused('These numbers have no filter of their own.');
        }
        $made = $this->value('stats', $given);
        if (!is_array($made)) {
            throw new \LogicException("{$this->named()} gives a " . get_debug_type($made) . ', not an array of Stat.');
        }
        $stats = [];
        foreach ($made as $label => $one) {
            $stat = match (true) {
                $one instanceof Stat => $one,
                is_string($label) && (is_int($one) || is_float($one) || is_string($one) || $one === null) => Stat::make(
                    $label,
                    $one,
                ),
                default => throw new \LogicException(
                    "{$this->named()} gives a "
                    . get_debug_type($one)
                    . ' among its numbers; give Stat::make(...), or a number by what it is called.',
                ),
            };
            $stats[] = $stat->draw();
        }
        return [
            'title' => $this->title($given),
            ...self::said(['text' => $this->value('text', $given)]),
            'stats' => $stats,
        ];
    }

    protected function belongs(): string
    {
        return 'they are numbers, for a page or an infolist.';
    }
}
