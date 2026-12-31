<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Layout\Note;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Report\Chart;
use Crab\Deck\Report\Stat;
use Crab\Deck\Report\Stats;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\Table;
use Crab\Tide\ModelQuery;
use Demo\GrowthReport;

final class Welcome extends Page
{
    private const array SCREENS = [
        [
            'screen' => 'Growth',
            'to' => '/p/growth',
            'for' => 'admin',
            'try' => 'Change the period, or the days of one chart. Follow a link under "What to do next".',
        ],
        [
            'screen' => 'Players',
            'to' => '/r/players',
            'for' => 'all',
            'try' => 'Search, sort by any head, and open one. Player 1 has the longest page, and player 3 is banned.',
        ],
        [
            'screen' => 'Tickets',
            'to' => '/r/tickets',
            'for' => 'all',
            'try' => 'Reply to one, close several at once, open one again.',
        ],
        [
            'screen' => 'Games',
            'to' => '/r/games',
            'for' => 'admin',
            'try' => 'Choose some and find their boxart, which goes on while you do something else. One in seven has none.',
        ],
        [
            'screen' => 'Catalogue',
            'to' => '/r/catalogue',
            'for' => 'admin',
            'try' => 'Edit a game with its releases, tags and box, whose picture you can cut.',
        ],
        [
            'screen' => 'News',
            'to' => '/r/news',
            'for' => 'admin',
            'try' => 'Write one: the title writes its address, and what is published needs a text and a date.',
        ],
        [
            'screen' => 'Saves',
            'to' => '/r/saves',
            'for' => 'admin',
            'try' => 'Nothing is said of this one in PHP but its model.',
        ],
    ];

    public string $label = 'What to try';
    public string $group = 'More';
    public string $mark = 'idea-01';

    public function content(): array
    {
        return [
            Note::make(static fn(Person $person): string => "Hello, {$person->name}.")->color('blue'),
            Stats::make('', static fn(array $report): array => [
                Stat::make('Players', $report['players'])
                    ->text('+' . number_format($report['joined']) . ' in 7 days')
                    ->mark('user-add-01')
                    ->trend($report['trend'])
                    ->link('/r/players'),
                Stat::make('Joined in 7 days', $report['joined'])->against(
                    $report['joined_before'],
                    'the 7 days before',
                ),
                Stat::make('Banned', $report['banned'])
                    ->mark('user-block-01')
                    ->link('/r/players?filter[status]=banned'),
            ])
                ->report(static fn(GrowthReport $growth): array => $growth->players('7'))
                ->wide()
                ->every(60),
            Chart::bar('Games played', static fn(GrowthReport $growth): array => $growth->played(14))
                ->text('By the day they were last played.')
                ->stacked()
                ->height(240)
                ->visible(self::isAdmin(...)),
            Chart::line('Active players', static fn(GrowthReport $growth): array => $growth->active(14))
                ->text('In the last 14 days.')
                ->min(0)
                ->height(240)
                ->visible(self::isAdmin(...)),
            Related::make('waiting', Tickets::class)
                ->label('Waiting for an answer')
                ->query(static fn(ModelQuery $tickets): ModelQuery => $tickets->where('is_open', true))
                ->table(
                    static fn(Table $table): Table => $table
                        ->filters()
                        ->bulkActions()
                        ->defaultSort('created_at')
                        ->perPage(5),
                )
                ->wide()
                ->every(60),
            Table::make('What there is to try')
                ->text('Each screen has something of its own.')
                ->rows(static fn(Person $person): array => array_values(array_filter(
                    self::SCREENS,
                    static fn(array $row): bool => $row['for'] === 'all' || $person->id === 'admin',
                )))
                ->columns(
                    Text::make('screen')->link(static fn(array $row): string => $row['to']),
                    Text::make('try')->label('Try this'),
                )
                ->wide(),
        ];
    }

    private static function isAdmin(Person $person): bool
    {
        return $person->id === 'admin';
    }
}
