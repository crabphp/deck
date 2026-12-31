<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Report\Chart;
use Crab\Deck\Report\Stat;
use Crab\Deck\Report\Stats;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Tide\ModelQuery;
use Crab\Validation\Data;
use Demo\OverviewReport;

/**
 * Where people arrive: a few numbers, each with its chart, and what waits to be seen to.
 */
final class Overview extends Page
{
    public string $mark = 'dashboard-square-01';

    public function filters(): array
    {
        return [SelectFilter::make('period')->options(OverviewReport::PERIODS)->default('90')];
    }

    public function content(): array
    {
        return [
            Stats::make('', self::numbers(...))->wide(),
            Chart::rank('Sessions by system', static fn(
                Data $filters,
                OverviewReport $report,
            ): array => $report->systems($filters->period))
                ->text('Choose one to see its games.')
                ->link(static fn(string $label): string => Games::address($label))
                ->span(5)
                ->visible(self::isAdmin(...)),
            Chart::heat('When they play', static fn(OverviewReport $report): array => $report->hours())
                ->text(
                    static fn(OverviewReport $report): string => "Quietest on {$report->quietest()} UTC. A good time for maintenance.",
                )
                ->unit('sessions', 'session')
                ->span(7)
                ->visible(self::isAdmin(...)),
            Related::make('waiting', Tickets::class)
                ->label('Waiting longest')
                ->text('High priority and nobody has replied.')
                ->more('/r/tickets?filter[priority]=2&filter[answered]=no&sort=created_at')
                ->query(
                    static fn(ModelQuery $tickets): ModelQuery => $tickets
                        ->where('is_open', true)
                        ->where('priority', 2)
                        ->whereDoesntHave('replies'),
                )
                ->table(
                    static fn(Table $table): Table => $table
                        ->columns(
                            Text::make('subject')
                                ->under('player.name')
                                ->picture(Image::make('player.avatar')->fallback('/avatars/none.svg')),
                            PlanBadge::make('player.plan'),
                            Text::make('created_at')->label('Sent')->since(short: true),
                        )
                        ->filters()
                        ->actions()
                        ->bulkActions()
                        ->defaultSort('created_at')
                        ->counted(false)
                        ->perPage(5)
                        ->cards()
                        ->empty('Nobody waits. Well done.'),
                )
                ->every(60)
                ->span(7),
            Related::make('newest', Players::class)
                ->label('Newest players')
                ->text('The last five to join.')
                ->more('/r/players?sort=-created_at')
                ->table(
                    static fn(Table $table): Table => $table
                        ->columns(
                            Text::make('name')
                                ->under(Text::make('created_at')->since(short: true))
                                ->picture(Image::make('avatar')->fallback('/avatars/none.svg')),
                            PlanBadge::make(),
                        )
                        ->filters()
                        ->actions()
                        ->bulkActions()
                        ->headerActions()
                        ->defaultSort('created_at', 'desc')
                        ->counted(false)
                        ->perPage(5)
                        ->cards(),
                )
                ->every(60)
                ->span(5),
        ];
    }

    /**
     * @return list<Stat>
     */
    private static function numbers(Data $filters, OverviewReport $report, Person $person): array
    {
        $period = (string) $filters->period;
        $before = $period === '365' ? 'the year before' : 'the ' . OverviewReport::PERIODS[$period] . ' before';
        $players = $report->counted('players', $period);
        $tickets = $report->counted('tickets', $period);
        $joined = Stat::make('New players', $players['now'])
            ->against($players['before'], $before)
            ->chart(
                $players['chart'],
                text: 'Accounts created',
                lines: ['Period before'],
                colors: [
                    'Period before' => 'gray',
                    'This period' => 'amber',
                ],
            );
        $sent = Stat::make('Tickets sent', $tickets['now'])
            ->against($tickets['before'], $before)
            ->lessIsBetter()
            ->chart(
                $tickets['chart'],
                text: 'Requests for help',
                lines: ['Period before'],
                colors: [
                    'Period before' => 'gray',
                    'This period' => 'amber',
                ],
            );
        if (!self::isAdmin($person)) {
            return [$joined, $sent];
        }
        $money = $report->money($period);
        $plays = $report->counted('plays', $period);
        return [
            Stat::make('Monthly revenue', $money['now'])
                ->unit('$')
                ->against($money['before'], $money['since'])
                ->chart(
                    ['labels' => $money['labels'], 'series' => $money['series']],
                    text: 'What paying players bring in a month, at the end of each period',
                    stacked: true,
                    colors: ['Plus' => 'blue', 'Pro' => 'amber'],
                ),
            $joined,
            Stat::make('Game sessions', $plays['now'])
                ->against($plays['before'], $before)
                ->chart(
                    $plays['chart'],
                    text: 'Every time a game was opened',
                    lines: ['Period before'],
                    colors: [
                        'Period before' => 'gray',
                        'This period' => 'amber',
                    ],
                ),
            $sent,
        ];
    }

    private static function isAdmin(Person $person): bool
    {
        return $person->id === 'admin';
    }
}
