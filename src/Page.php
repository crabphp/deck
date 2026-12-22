<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Action\Act;
use Crab\Deck\Table\Filter;

/**
 * A page of the panel that is about no one row, such as a report. The one
 * that is given to DeckPlugin first is where people arrive.
 *
 *     final class Growth extends Page
 *     {
 *         public string $mark = 'chart';
 *
 *         public function filters(): array
 *         {
 *             return [SelectFilter::make('window')->options(['7' => '7 days', '30' => '30 days'])->default('30')];
 *         }
 *
 *         public function content(): array
 *         {
 *             return [
 *                 Stats::make('Money', fn (Data $filters, GrowthReport $growth): array => ...)->anchor('money'),
 *                 Chart::line('MRR', fn (Data $filters, GrowthReport $growth): array => ...)->unit('USD'),
 *                 Related::make('new_players', Players::class)->wide(),
 *             ];
 *         }
 *     }
 *
 * Closures are given what is chosen in the filters as Data, the person, and
 * any service. Numbers, charts and tables are each asked for on their own,
 * when they come into view; the rest is written with the page.
 *
 * Like a resource it is described once a worker, and holds nothing of a request.
 */
abstract class Page
{
    /**
     * What it is called in the menu; made from the class's name when empty.
     */
    public string $label = '';

    /**
     * The heading it stands under in the menu; none when empty.
     */
    public string $group = '';

    /**
     * Its icon in the menu, by its name among Hugeicons' free ones; none when empty: "home-01".
     */
    public string $mark = '';

    /**
     * A sentence under its title.
     */
    public string $text = '';

    /**
     * The page, for link(), url() and Done: Growth::to(), or a part of it by its anchor, and set as its filters say:
     * Growth::to('money', ['window' => '7']).
     *
     * @param array<string, string> $filters
     */
    final public static function to(string $anchor = '', array $filters = []): string
    {
        return (
            '/p/'
            . Panel::slug(new \ReflectionClass(static::class)->getShortName())
            . ($filters === [] ? '' : '?' . http_build_query(['filter' => $filters], '', '&', PHP_QUERY_RFC3986))
            . ($anchor === '' ? '' : "#{$anchor}")
        );
    }

    /**
     * What all of the page is narrowed by. A SelectFilter says what it offers with options().
     *
     * @return list<Filter>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * What can be done at its head, about no row. Access::may() is asked for each by its name, with the page.
     *
     * @return list<Act>
     */
    public function actions(): array
    {
        return [];
    }

    /**
     * @return list<Block>
     */
    abstract public function content(): array;
}
