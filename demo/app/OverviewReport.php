<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database;
use Demo\Models\System;

/**
 * What the page Overview is made of: a period, cut into days, weeks or months, and the one before it.
 */
final readonly class OverviewReport
{
    public const array PERIODS = ['7' => '7 days', '30' => '30 days', '90' => '90 days', '365' => '12 months'];

    /**
     * What a plan costs a month, in dollars. The demo knows of no payments, and counts a plan from the day its player joined.
     */
    private const array PRICES = ['Pro' => 9.99, 'Plus' => 3.99];
    private const array DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {}

    /**
     * What is earned a month at the end of each step, by plan, and what it was as the period began.
     *
     * @return array{now: float, before: float, since: string, labels: list<string>, series: array<string, list<float>>}
     */
    public function money(string $period): array
    {
        $steps = $this->steps($period);
        $byPlan = [];
        foreach ($this->db
            ->table('players')
            ->select('plan')
            ->selectRaw('substr(created_at, 1, 10) as day, count(*) as number')
            ->where('plan', '!=', 'free')
            ->groupBy('plan')
            ->groupByRaw('substr(created_at, 1, 10)')
            ->get() as $row) {
            $byPlan[ucfirst((string) $row['plan'])][(string) $row['day']] = (int) $row['number'];
        }
        $at = static fn(string $plan, string $day): float => round(
            self::PRICES[$plan] * self::sum($byPlan[$plan] ?? [], '', $day),
            2,
        );
        $series = [];
        foreach (['Plus', 'Pro'] as $plan) {
            $series[$plan] = array_map(static fn(array $step): float => $at($plan, $step['to']), $steps);
        }
        $first = $steps[0]['from'];
        $last = $steps[count($steps) - 1]['to'];
        return [
            'now' => $at('Plus', $last) + $at('Pro', $last),
            'before' => $at('Plus', $first) + $at('Pro', $first),
            'since' => new \DateTimeImmutable($first)->format('j M'),
            'labels' => array_column($steps, 'label'),
            'series' => $series,
        ];
    }

    /**
     * How many rows there are of each step by when they were made, and in the same step of the period before.
     *
     * @param string $of "players", "tickets" or "plays".
     * @return array{now: int, before: int, chart: array{labels: list<string>, series: array<string, list<int>>}}
     */
    public function counted(string $of, string $period): array
    {
        $byDay = $of === 'plays'
            ? $this->db->table('plays')->select('day')->selectRaw('sum(number) as number')->groupBy('day')
            : $this->db
                ->table($of)
                ->selectRaw('substr(created_at, 1, 10) as day, count(*) as number')
                ->groupByRaw('substr(created_at, 1, 10)');
        $days = array_map(intval(...), array_column($byDay->get(), 'number', 'day'));
        $steps = $this->steps($period);
        $now = array_map(static fn(array $step): int => self::sum($days, $step['from'], $step['to']), $steps);
        $before = array_map(static fn(array $step): int => self::sum($days, $step['was'], $step['until']), $steps);
        return [
            'now' => array_sum($now),
            'before' => array_sum($before),
            'chart' => [
                'labels' => array_column($steps, 'label'),
                'series' => ['This period' => $now, 'Period before' => $before],
            ],
        ];
    }

    /**
     * How often games of each system were opened, the most first.
     *
     * @return array<string, int> By the systems' names.
     */
    public function systems(string $period): array
    {
        $rows = $this->db
            ->table('plays')
            ->select('system')
            ->selectRaw('sum(number) as number')
            ->where('day', '>=', $this->steps($period)[0]['from'])
            ->groupBy('system')
            ->get();
        $systems = [];
        foreach ($rows as $row) {
            $systems[System::from((string) $row['system'])->label()] = (int) $row['number'];
        }
        arsort($systems);
        return $systems;
    }

    /**
     * How often games are opened in each hour of a week.
     *
     * @return array{labels: list<string>, series: array<string, list<int>>}
     */
    public function hours(): array
    {
        $series = array_fill_keys(self::DAYS, array_fill(0, 24, 0));
        foreach ($this->db->table('play_hours')->get() as $row) {
            $series[self::DAYS[(int) $row['weekday']]][(int) $row['hour']] = (int) $row['number'];
        }
        return ['labels' => array_map(self::hour(...), range(0, 23)), 'series' => $series];
    }

    /**
     * When the fewest play, for two hours in a row.
     */
    public function quietest(): string
    {
        $least = PHP_INT_MAX;
        $said = '';
        foreach ($this->hours()['series'] as $day => $numbers) {
            for ($hour = 0; $hour < 23; $hour++) {
                $sum = $numbers[$hour] + $numbers[$hour + 1];
                if ($sum < $least) {
                    $least = $sum;
                    $said = "{$day}, " . self::hour($hour) . '–' . self::hour($hour + 2);
                }
            }
        }
        return $said;
    }

    /**
     * The steps of a period, each with the days it goes from and to, that one not counted, and those of the period before.
     *
     * @return non-empty-list<array{label: string, from: string, to: string, was: string, until: string}>
     */
    private function steps(string $period): array
    {
        $end = $this->clock->now()->modify('tomorrow');
        $steps = [];
        if ($period === '365') {
            $month = $end->modify('-1 day')->modify('first day of this month');
            for ($ago = 11; $ago >= 0; $ago--) {
                $from = $month->modify("-{$ago} months");
                $was = $from->modify('-1 year');
                $steps[] = self::step(
                    $from->format('M'),
                    $from,
                    $from->modify('+1 month'),
                    $was,
                    $was->modify('+1 month'),
                );
            }
            return $steps;
        }
        $length = $period === '90' ? 7 : 1;
        $count = $period === '90' ? 13 : (int) $period;
        $whole = $count * $length;
        for ($ago = $count; $ago > 0; $ago--) {
            $from = $end->modify('-' . ($ago * $length) . ' days');
            $to = $from->modify("+{$length} days");
            $steps[] = self::step(
                $from->format('j M'),
                $from,
                $to,
                $from->modify("-{$whole} days"),
                $to->modify("-{$whole} days"),
            );
        }
        return $steps;
    }

    /**
     * @return array{label: string, from: string, to: string, was: string, until: string}
     */
    private static function step(
        string $label,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
        \DateTimeImmutable $was,
        \DateTimeImmutable $until,
    ): array {
        return [
            'label' => $label,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'was' => $was->format('Y-m-d'),
            'until' => $until->format('Y-m-d'),
        ];
    }

    /**
     * @param array<string, int> $days
     */
    private static function sum(array $days, string $from, string $to): int
    {
        return array_sum(array_filter(
            $days,
            static fn(string $day): bool => $day >= $from && $day < $to,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    private static function hour(int $hour): string
    {
        return str_pad((string) $hour, 2, '0', STR_PAD_LEFT) . ':00';
    }
}
