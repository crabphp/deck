<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Async\Async;
use Crab\Contracts\Cache\Cache;
use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database;

/**
 * What the page Growth is made of. Each part of the page is a request of its
 * own, so what several of them need is worked out once and kept: for 15
 * minutes it is given as it is, and for a day more the old one is given at
 * once while one caller makes the new one. The first time, when there is
 * none yet, one makes it and the others wait for it.
 */
final readonly class GrowthReport
{
    public const array WINDOWS = ['7' => '7 days', '30' => '30 days', '90' => '90 days', 'all' => 'All time'];

    /**
     * What a plan costs a month, in dollars. The demo knows of no payments.
     */
    private const array PRICES = ['plus' => 3.99, 'pro' => 9.99];
    private const int FRESH = 900;
    private const int KEPT = 86_400;
    private const int MAKES = 60;

    public function __construct(
        private Database $db,
        private Cache $cache,
        private Clock $clock,
        private Async $async,
    ) {}

    /**
     * Who came, and what they pay: now, and in as many days before.
     *
     * @return array{joined: int, joined_before: int|null, paying: int, paying_before: int|null, monthly: float, monthly_before: float|null, players: int, banned: int, trend: list<int>, plans: array<string, int>, since: string}
     */
    public function players(?string $window): array
    {
        return $this->kept('players', $window, function (?int $days): array {
            $all = $this->joined();
            $from = $days === null ? null : $this->day($days - 1);
            $before = $days === null ? null : $this->day((2 * $days) - 1);
            $sum = static fn(\Closure $which, \Closure $what): int|float => array_sum(array_map($what, array_filter(
                $all,
                $which,
            )));
            $count = static fn(array $row): int => $row['number'];
            $paid = static fn(array $row): int => isset(self::PRICES[$row['plan']]) ? $row['number'] : 0;
            $price = static fn(array $row): float => $row['number'] * (self::PRICES[$row['plan']] ?? 0.0);
            $any = static fn(): bool => true;
            $earlier = static fn(array $row): bool => $from !== null && $row['day'] < $from;
            $byDay = [];
            foreach ($all as $row) {
                $byDay[$row['day']] = ($byDay[$row['day']] ?? 0) + $row['number'];
            }
            $plans = ['free' => 0, 'plus' => 0, 'pro' => 0];
            foreach (array_filter(
                $all,
                static fn(array $row): bool => $from === null || $row['day'] >= $from,
            ) as $row) {
                $plans[$row['plan']] += $row['number'];
            }
            return [
                'joined' => array_sum($plans),
                'joined_before' => $before === null
                    ? null
                    : $sum(static fn(array $row): bool => $row['day'] >= $before && $row['day'] < $from, $count),
                'paying' => $sum($any, $paid),
                'paying_before' => $from === null ? null : $sum($earlier, $paid),
                'monthly' => round($sum($any, $price), 2),
                'monthly_before' => $from === null ? null : round($sum($earlier, $price), 2),
                'players' => $sum($any, $count),
                'banned' => $this->db->table('players')->whereNotNull('banned_at')->count(),
                'trend' => array_map(static fn(string $day): int => $byDay[$day] ?? 0, $this->days(14)),
                'plans' => $plans,
                'since' => new \DateTimeImmutable($from ?? (string) array_key_first($byDay))->format('j M Y'),
            ];
        });
    }

    /**
     * What is earned a month, at the end of each day, by plan.
     *
     * @return array{labels: list<string>, series: array<string, list<float>>}
     */
    public function monthly(?string $window): array
    {
        return $this->kept('monthly', $window, function (?int $days): array {
            $days = $this->days(min($days ?? 365, 365));
            $sums = ['plus' => 0.0, 'pro' => 0.0];
            $series = ['Plus' => [], 'Pro' => []];
            $all = $this->joined();
            $at = 0;
            foreach ($days as $day) {
                for (; isset($all[$at]) && $all[$at]['day'] <= $day; $at++) {
                    if (!isset($sums[$all[$at]['plan']])) {
                        continue;
                    }

                    $sums[$all[$at]['plan']] += $all[$at]['number'] * self::PRICES[$all[$at]['plan']];
                }
                $series['Plus'][] = round($sums['plus'], 2);
                $series['Pro'][] = round($sums['pro'], 2);
            }
            return ['labels' => self::written($days), 'series' => $series];
        });
    }

    /**
     * Players who came and players who were banned, the latter below the line, by week.
     *
     * @return array{labels: list<string>, series: array<string, list<int>>}
     */
    public function cameAndWent(?string $window): array
    {
        return $this->kept('came', $window, function (?int $days): array {
            $weeks = $came = $went = [];
            foreach ($this->days(min($days ?? 182, 182)) as $day) {
                $weeks[$this->weekOf($day)] = 0;
            }
            $came = $went = $weeks;
            foreach ($this->joined() as $row) {
                $week = $this->weekOf($row['day']);
                if (isset($came[$week])) {
                    $came[$week] += $row['number'];
                }
            }
            foreach ($this->byDay('players', 'banned_at') as $day => $number) {
                $week = $this->weekOf($day);
                if (isset($went[$week])) {
                    $went[$week] -= $number;
                }
            }
            return [
                'labels' => self::written(array_keys($weeks)),
                'series' => ['Joined' => array_values($came), 'Banned' => array_values($went)],
            ];
        });
    }

    /**
     * Games that were played last on each day, by system.
     *
     * @return array{labels: list<string>, series: array<string, list<int>>}
     */
    public function played(int $days): array
    {
        return $this->kept("played.{$days}", null, function () use ($days): array {
            $dates = $this->days($days);
            $series = [];
            foreach ($this->db
                ->table('games')
                ->select('system')
                ->selectRaw('date(played_at) as day, count(*) as number')
                ->where('played_at', '>=', $dates[0])
                ->groupBy('system')
                ->groupByRaw('date(played_at)')
                ->orderBy('system')
                ->get() as $row) {
                $series[(string) $row['system']] ??= array_fill_keys($dates, 0);
                $series[(string) $row['system']][(string) $row['day']] = (int) $row['number'];
            }
            $named = [];
            foreach ($series as $system => $values) {
                $named[Models\System::from($system)->label()] = array_values(array_intersect_key(
                    $values,
                    array_flip($dates),
                ));
            }
            return ['labels' => self::written($dates), 'series' => $named];
        });
    }

    /**
     * @return array<string, int> Players who had a game last played on each day.
     */
    public function active(int $days): array
    {
        return $this->kept("active.{$days}", null, function () use ($days): array {
            $dates = $this->days($days);
            $players = array_column(
                $this->db
                    ->table('games')
                    ->selectRaw('date(played_at) as day, count(distinct player_id) as number')
                    ->where('played_at', '>=', $dates[0])
                    ->groupByRaw('date(played_at)')
                    ->get(),
                'number',
                'day',
            );
            $active = array_map(static fn(string $day): int => (int) ($players[$day] ?? 0), $dates);
            return array_combine(self::written($dates), $active);
        });
    }

    /**
     * How much was added each day, in bytes.
     *
     * @return array<string, int>
     */
    public function added(?string $window): array
    {
        return $this->kept('added', $window, function (?int $days): array {
            $dates = $this->days(min($days ?? 365, 365));
            $sizes = array_column(
                $this->db
                    ->table('games')
                    ->selectRaw('date(created_at) as day, sum(size) as size')
                    ->where('created_at', '>=', $dates[0])
                    ->groupByRaw('date(created_at)')
                    ->get(),
                'size',
                'day',
            );
            return array_combine(
                self::written($dates),
                array_map(static fn(string $day): int => (int) ($sizes[$day] ?? 0), $dates),
            );
        });
    }

    /**
     * What there is of each system, the largest first.
     *
     * @return list<array{system: string, games: int, players: int, size: int, share: float}>
     */
    public function systems(): array
    {
        return $this->kept('systems', null, function (): array {
            $rows = $this->db
                ->table('games')
                ->select('system')
                ->selectRaw('count(*) as games, count(distinct player_id) as players, sum(size) as size')
                ->groupBy('system')
                ->orderBy('games', 'desc')
                ->get();
            $all = array_sum(array_column($rows, 'games'));
            return array_map(static fn(array $row): array => [
                'system' => Models\System::from((string) $row['system'])->label(),
                'games' => (int) $row['games'],
                'players' => (int) $row['players'],
                'size' => (int) $row['size'],
                'share' => round(((int) $row['games'] / $all) * 100, 1),
            ], $rows);
        });
    }

    /**
     * The games most players have.
     *
     * @return list<array{title: string, players: int, paying: float, last: \DateTimeImmutable}>
     */
    public function topGames(?string $window): array
    {
        return $this->kept('top', $window, function (?int $days): array {
            $query = $this->db
                ->table('games')
                ->join('players', 'players.id', '=', 'games.player_id')
                ->select('games.title')
                ->selectRaw(
                    "count(distinct games.player_id) as players, sum(case when players.plan = 'free' then 0 else 1 end) as paying, count(*) as copies, max(games.played_at) as last",
                )
                ->groupBy('games.title')
                ->orderBy('players', 'desc')
                ->orderBy('games.title')
                ->limit(10);
            if ($days !== null) {
                $query->where('games.played_at', '>=', $this->day($days - 1));
            }
            return array_map(static fn(array $row): array => [
                'title' => (string) $row['title'],
                'players' => (int) $row['players'],
                'paying' => round(((int) $row['paying'] / (int) $row['copies']) * 100, 1),
                'last' => new \DateTimeImmutable((string) $row['last']),
            ], $query->get());
        });
    }

    /**
     * How far those who joined came, by the month they joined: what a month that is not over cannot tell yet is null, and not 0.
     *
     * @return list<array{month: string, joined: int, steps: array<string, float|null>}>
     */
    public function funnel(): array
    {
        return $this->kept('funnel', null, function (): array {
            $rows = $this->db->select(
                'select substr(players.created_at, 1, 7) as month, count(*) as joined,
                    sum(case when exists (select 1 from games where games.player_id = players.id) then 1 else 0 end) as added,
                    sum(case when exists (select 1 from games where games.player_id = players.id and games.played_at is not null) then 1 else 0 end) as played,
                    sum(case when exists (select 1 from saves where saves.player_id = players.id) then 1 else 0 end) as saved,
                    sum(case when plan = ? then 0 else 1 end) as paid
                from players group by substr(players.created_at, 1, 7) order by month desc limit 6',
                ['free'],
            );
            $now = $this->clock->now()->format('Y-m');
            return array_map(
                static function (array $row) use ($now): array {
                    $joined = (int) $row['joined'];
                    $steps = ['Added a game' => 'added', 'Played' => 'played', 'Saved' => 'saved', 'Pays' => 'paid'];
                    $steps = array_map(
                        // Whoever joined this month may still pay.
                        static fn(string $step): ?float => $step === 'paid' && $row['month'] === $now
                            ? null
                            : round(((int) $row[$step] / $joined) * 100, 1),
                        $steps,
                    );
                    return [
                        'month' => new \DateTimeImmutable("{$row['month']}-01")->format('F Y'),
                        'joined' => $joined,
                        'steps' => $steps,
                        ...$steps,
                    ];
                },
                $rows,
            );
        });
    }

    /**
     * What is worth doing next, with the part of the page that says why.
     *
     * @return list<array{text: string, why: string, weight: string}>
     */
    public function focus(?string $window): array
    {
        $players = $this->players($window);
        $funnel = $this->funnel();
        $focus = [];
        if ($players['joined_before'] !== null && $players['joined'] < $players['joined_before']) {
            $focus[] = [
                'text' => 'Fewer players joined than in the days before.',
                'why' => 'came',
                'weight' => 'High',
            ];
        }
        $pays = array_filter(array_column(array_column($funnel, 'steps'), 'Pays'), is_float(...));
        if ($pays !== [] && (max($pays) - min($pays)) > 5) {
            $focus[] = [
                'text' => 'Some months brought players who pay, and others did not.',
                'why' => 'funnel',
                'weight' => 'High',
            ];
        }
        $focus[] = [
            'text' => $this->systems()[0]['system'] . ' is what most games are for.',
            'why' => 'systems',
            'weight' => 'Low',
        ];
        return $focus;
    }

    /**
     * When the numbers were counted, for whoever wonders.
     */
    public function countedAt(?string $window): \DateTimeImmutable
    {
        return $this->kept('counted', $window, fn(): \DateTimeImmutable => $this->clock->now());
    }

    /**
     * Has all of it counted again by whoever looks at it next.
     */
    public function forget(): void
    {
        $this->cache->set('growth.version', bin2hex(random_bytes(6)), null);
    }

    /**
     * @template T
     * @param \Closure(int|null): T $make Given the days, or null for all time.
     * @return T
     */
    private function kept(string $what, ?string $window, \Closure $make): mixed
    {
        $days = $window === null || $window === 'all' ? null : (int) $window;
        $version = $this->cache->get('growth.version', 'first');
        // The day is in it, as what is counted by days is another thing tomorrow.
        $key = "growth.{$version}.{$what}." . ($days ?? 'all') . '.' . $this->day(0);
        $give = fn(): mixed => $this->cache->flexible($key, self::FRESH, self::KEPT, static fn(): mixed => $make(
            $days,
        ));
        while (!$this->cache->has($key)) {
            $lock = $this->cache->lock($key, self::MAKES);
            if ($lock !== null) {
                try {
                    return $give();
                } finally {
                    $lock->release();
                }
            }
            $this->async->sleep(0.02);
        }
        return $give();
    }

    /**
     * How many joined on each day with each plan, the first day first.
     *
     * @return list<array{day: string, plan: string, number: int}>
     */
    private function joined(): array
    {
        return array_map(
            static fn(array $row): array => [
                'day' => (string) $row['day'],
                'plan' => (string) $row['plan'],
                'number' => (int) $row['number'],
            ],
            $this->db
                ->table('players')
                ->select('plan')
                ->selectRaw('date(created_at) as day, count(*) as number')
                ->groupBy('plan')
                ->groupByRaw('date(created_at)')
                ->orderBy('day')
                ->get(),
        );
    }

    /**
     * @return array<string, int>
     */
    private function byDay(string $table, string $column): array
    {
        return array_map(
            intval(...),
            array_column(
                $this->db
                    ->table($table)
                    ->selectRaw("date({$column}) as day, count(*) as number")
                    ->whereNotNull($column)
                    ->groupByRaw("date({$column})")
                    ->get(),
                'number',
                'day',
            ),
        );
    }

    private function day(int $ago): string
    {
        return $this->clock->now()->modify("-{$ago} days")->format('Y-m-d');
    }

    /**
     * @return non-empty-list<string> So many days until today.
     */
    private function days(int $count): array
    {
        return array_map($this->day(...), range($count - 1, 0));
    }

    /**
     * The Monday of its week.
     */
    private function weekOf(string $day): string
    {
        return new \DateTimeImmutable($day)
            ->modify('monday this week')
            ->format('Y-m-d');
    }

    /**
     * @param list<string> $days
     * @return list<string>
     */
    private static function written(array $days): array
    {
        return array_map(static fn(string $day): string => new \DateTimeImmutable($day)->format('j M'), $days);
    }
}
