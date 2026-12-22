<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Report\Chart;
use Crab\Deck\Report\Stat;
use Crab\Deck\Report\Stats;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\Table;
use Crab\Tide\ModelQuery;
use Demo\GrowthReport;

final class Welcome extends Page
{
    public string $label = 'Home';
    public string $mark = 'home-01';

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
                    ->link('/r/players?filter[banned_at]=yes'),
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
            Section::make('What there is to try')
                ->text('Each screen has something of its own.')
                ->schema(
                    Note::make(
                        'Growth: a report with one filter for all of it, parts that load as they are seen, and links from one to another.',
                    )->visible(self::isAdmin(...)),
                    Note::make(
                        'Players: search, sort by any head, filter, and open one. Player 1 has the longest page, and player 3 is banned. Ban one with a reason: a player on Pro is not banned without.',
                    ),
                    Note::make('Tickets: reply to one, close several at once, open one again.'),
                    Note::make(
                        'Games: choose some and find their boxart, which goes on while you do something else. One in seven has none.',
                    )->visible(self::isAdmin(...)),
                    Note::make(
                        'Catalogue: a game with its releases, its box and its tags in one form. Two releases cannot have one SHA-1.',
                    )->visible(self::isAdmin(...)),
                    Note::make(
                        'News: the title writes the slug, the kind changes the sections, and what is published needs a text and a date.',
                    )->visible(self::isAdmin(...)),
                    Note::make('Saves: nothing is said in PHP but the model.')->visible(self::isAdmin(...)),
                ),
        ];
    }

    private static function isAdmin(Person $person): bool
    {
        return $person->id === 'admin';
    }
}
