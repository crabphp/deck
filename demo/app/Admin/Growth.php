<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Action\Action;
use Crab\Deck\Action\LinkAction;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Report\Chart;
use Crab\Deck\Report\Stat;
use Crab\Deck\Report\Stats;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\ToggleFilter;
use Crab\Tide\ModelQuery;
use Crab\Validation\Data;
use Demo\GrowthReport;
use Demo\Storage;

/**
 * A report with a filter for all of it. What it is made of is worked out and kept by GrowthReport.
 */
final class Growth extends Page
{
    public string $group = 'More';
    public string $mark = 'chart-line-data-01';
    public string $text = 'Players, what they pay and what they play. Counted every 15 minutes, and made up like everything here.';

    public function filters(): array
    {
        return [
            SelectFilter::make('window')->label('Period')->options(GrowthReport::WINDOWS)->default('30'),
            ToggleFilter::make('paying')->label('Newest: only who pays'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('refresh')
                ->mark('refresh')
                ->run(static fn(GrowthReport $growth) => $growth->forget())
                ->done('Counted again'),
            Action::make('count-ahead')
                ->label('Count all periods')
                ->mark('clock-01')
                ->color('gray')
                ->queued()
                ->run(static function (GrowthReport $growth): void {
                    foreach (array_keys(GrowthReport::WINDOWS) as $window) {
                        $growth->players((string) $window);
                        $growth->monthly((string) $window);
                        $growth->topGames((string) $window);
                    }
                }),
        ];
    }

    public function content(): array
    {
        return [
            Stats::make('Players and money', static fn(array $report, Data $filters): array => [
                Stat::make('Joined', $report['joined'])
                    ->against($report['joined_before'], self::before($filters))
                    ->trend($report['trend']),
                Stat::make('Paying now', $report['paying'])->against($report['paying_before'], self::before($filters)),
                Stat::make('Earned a month', $report['monthly'])
                    ->unit('USD')
                    ->against($report['monthly_before'], self::before($filters)),
                Stat::make('A paying player brings', $report['monthly'] / max(1, $report['paying']))
                    ->unit('USD')
                    ->text('a month'),
                Stat::make('Who pays', round(($report['paying'] / max(1, $report['players'])) * 100, 1))
                    ->unit('%')
                    ->text('of all players'),
                Stat::make('Banned', $report['banned'])
                    ->mark('user-block-01')
                    ->link('/r/players?filter[status]=banned'),
            ])
                ->text(static fn(array $report): string => "Since {$report['since']}.")
                ->report(static fn(Data $filters, GrowthReport $growth): array => $growth->players($filters->window))
                ->anchor('money')
                ->wide(),
            Chart::line('Earned a month', static fn(
                Data $filters,
                GrowthReport $growth,
            ): array => $growth->monthly($filters->window))
                ->text('At the end of each day, by plan. A year at most.')
                ->unit('USD')
                ->min(0)
                ->anchor('monthly')
                ->height(280),
            Chart::bar('Came and went', static fn(
                Data $filters,
                GrowthReport $growth,
            ): array => $growth->cameAndWent($filters->window))
                ->text('Players who joined, and below the line those who were banned, by week.')
                ->unit('players', 'player')
                ->stacked()
                ->colors(['Joined' => 'green', 'Banned' => 'red'])
                ->anchor('came')
                ->height(280),
            // Hours and players have nothing to do with one another's numbers: two charts, on the same days.
            Chart::bar('Played, by system', static fn(
                Data $filters,
                GrowthReport $growth,
            ): array => $growth->played((int) $filters->days))
                ->filters(self::days())
                ->text('Games that were last played on each day.')
                ->unit('games', 'game')
                ->stacked()
                ->anchor('played')
                ->height(280),
            Chart::line('Active players', static fn(
                Data $filters,
                GrowthReport $growth,
            ): array => $growth->active((int) $filters->days))
                ->filters(self::days())
                ->text('Whose games were last played on each day.')
                ->unit('players', 'player')
                ->min(0)
                ->height(280),
            Table::make('How far they came')
                ->text('By the month they joined, of all who joined then. "—" is what cannot be known yet.')
                ->rows(static fn(GrowthReport $growth): array => $growth->funnel())
                ->columns(Text::make('month'), Text::make('joined'), ...array_map(self::percent(...), [
                    'Added a game',
                    'Played',
                    'Saved',
                    'Pays',
                ]))
                ->anchor('funnel'),
            Chart::line('How far they came, drawn', static fn(array $report): array => [
                'labels' => array_keys($report[0]['steps'] ?? []),
                'series' => array_map(array_values(...), array_column($report, 'steps', 'month')),
            ])
                ->report(static fn(GrowthReport $growth): array => $growth->funnel())
                ->unit('%')
                ->min(0)
                ->max(100)
                ->empty('Nobody has joined yet.'),
            Table::make('Top games')
                ->text('Those most players have, of what was played in this period.')
                ->rows(static fn(Data $filters, GrowthReport $growth): array => $growth->topGames($filters->window))
                ->columns(
                    Text::make('title'),
                    Text::make('players'),
                    self::percent('paying')->label('Copies of who pays'),
                    Text::make('last')->label('Last played')->since(),
                )
                ->empty('Nothing was played in this period.')
                ->anchor('games'),
            Table::make('Systems')
                ->rows(static fn(GrowthReport $growth): array => $growth->systems())
                ->columns(
                    Text::make('system'),
                    Text::make('games'),
                    self::percent('share'),
                    Text::make('players'),
                    Text::make('size')->fileSize(),
                )
                ->anchor('systems'),
            Chart::bar('Added each day', static fn(
                Data $filters,
                GrowthReport $growth,
            ): array => $growth->added($filters->window))
                ->text('The size of what was uploaded.')
                ->fileSize()
                ->wide()
                ->height(220),
            Section::make('Who joined, by plan')
                ->text('In this period.')
                ->columns(2)
                ->actions(
                    LinkAction::make('all-players')
                        ->label('All players')
                        ->mark('arrow-right-01')
                        ->color('gray')
                        ->url('/r/players'),
                )
                ->schema(
                    Stats::make('Players', static fn(Data $filters, GrowthReport $growth): array => array_combine(
                        ['Free', 'Plus', 'Pro'],
                        $growth->players($filters->window)['plans'],
                    )),
                    Text::make('counted_at')
                        ->label('Counted')
                        ->state(static fn(
                            Data $filters,
                            GrowthReport $growth,
                        ): \DateTimeImmutable => $growth->countedAt($filters->window))
                        ->since(),
                ),
            Table::make('What to do next')
                ->rows(static fn(Data $filters, GrowthReport $growth): array => $growth->focus($filters->window))
                ->columns(
                    Text::make('text')
                        ->label('What')
                        ->link(static fn(array $row): string => "#{$row['why']}"),
                    Text::make('weight')->label('Weight')->badge(['High' => 'red', 'Low' => 'gray']),
                )
                ->anchor('focus'),
            Related::make('newest', Players::class)
                ->label('Newest players')
                ->text('As they come: asked for again each minute.')
                ->query(static fn(ModelQuery $players, Data $filters): ModelQuery => $filters->paying
                    ? $players->where('plan', '!=', 'free')
                    : $players)
                ->table(
                    static fn(Table $table): Table => $table
                        ->columns(
                            Text::make('name')->searchable(),
                            PlanBadge::make(),
                            Text::make('created_at')->label('Joined')->since()->sortable(),
                            Computed::make('storage', static fn(
                                array $rows,
                                Storage $storage,
                            ): array => $storage->used(array_column($rows, 'id')))->fileSize(),
                        )
                        ->filters(SelectFilter::make('plan'))
                        ->bulkActions()
                        ->defaultSort('created_at', 'desc')
                        ->perPage(10),
                )
                ->wide()
                ->every(60)
                ->anchor('newest'),
            Note::make('Nobody pays for anything here: the prices are the demo\'s own.')->color('gray'),
        ];
    }

    private static function days(): SelectFilter
    {
        return SelectFilter::make('days')
            ->options(['14' => 'Last 14 days', '30' => 'Last 30 days', '60' => 'Last 60 days'])
            ->default('30');
    }

    private static function percent(string $name): Text
    {
        return Text::make($name)
            ->label($name === strtolower($name) ? ucfirst($name) : $name)
            ->placeholder('—')
            ->format(static fn(float $value): string => "{$value}%");
    }

    private static function before(Data $filters): string
    {
        return "the {$filters->window} days before";
    }
}
