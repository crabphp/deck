<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Connection;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Database\Query;
use Crab\Contracts\Queue\Queue;
use Crab\Deck\Person;
use Crab\Tide\Model;
use Psr\Container\ContainerInterface;

/**
 * Actions that go on after their answer: in deck_runs what was begun and by
 * whom, and in deck_run_rows each row it is for and how that went. A row is
 * done by a job of the application's queue, pushed in the same transaction,
 * so that a run is never without its jobs.
 *
 * @internal
 */
final readonly class Runs
{
    private const string RUNS = 'deck_runs';
    private const string ROWS = 'deck_run_rows';

    public const string WAITING = 'waiting';
    public const string RUNNING = 'running';
    public const string DONE = 'done';
    public const string FAILED = 'failed';

    /**
     * Seconds a run is kept once it was begun: a week.
     */
    private const int KEPT = 604_800;

    /**
     * Failed rows that are told. How many there are is told of all.
     */
    private const int TOLD = 100;

    public function __construct(
        private Database $db,
        private Clock $clock,
        private ContainerInterface $container,
    ) {}

    /**
     * @param list<Model> $rows None for an action that is about none.
     * @param array<string, mixed>|null $sent The form's values, as they were sent: they are read again when each row is done.
     * @return array<string, mixed> Done, as the browser is told it.
     */
    public function begin(Found $found, Action $action, array $rows, ?array $sent): array
    {
        $id = bin2hex(random_bytes(16));
        $listed = $rows === [] ? null : $found->listed();
        $label = $action->title($found->given);
        $count = count($rows);
        $now = $this->now();
        $lines = [];
        foreach ($rows === [] ? [null] : $rows as $index => $row) {
            $lines[] = [
                'run' => $id,
                'place' => $index,
                'row_key' => $row === null ? null : (string) $listed?->keyOf($row),
                'title' => mb_substr($row === null ? $label : (string) $listed?->titleOf($row, $found->given), 0, 255),
                'state' => self::WAITING,
            ];
        }
        $queue = $this->container->get(Queue::class);
        $this->db->transaction(static function (Connection $db) use (
            $id,
            $found,
            $label,
            $sent,
            $now,
            $lines,
            $queue,
        ): void {
            foreach ($db
                ->table(self::RUNS)
                ->where('begun_at', '<', $now - self::KEPT)
                ->limit(20)
                ->pluck('token') as $old) {
                $db->table(self::ROWS)->where('run', $old)->delete();
                $db->table(self::RUNS)->where('token', $old)->delete();
            }
            $db->table(self::RUNS)->insert([
                'token' => $id,
                'person' => $found->given->typed(Person::class)->id,
                'title' => mb_substr($label, 0, 255),
                'spot' => json_encode($found->spot->toArray(), JSON_THROW_ON_ERROR),
                'sent' => $sent === null ? null : json_encode($sent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'begun_at' => $now,
            ]);
            foreach (array_chunk($lines, 100) as $some) {
                $db->table(self::ROWS)->insertMany($some);
            }
            foreach ($lines as $line) {
                $queue->within($db)->push(RunLater::class, run: $id, place: $line['place']);
            }
        });
        return [
            'message' => $listed === null
                ? "{$label} has begun."
                : "{$label} has begun for {$count} {$listed->counted($count)}.",
            'run' => $id,
        ];
    }

    /**
     * Forgets what was begun more than a week ago, and says how many there were.
     */
    public function clear(): int
    {
        $count = 0;
        do {
            $old = $this->db
                ->table(self::RUNS)
                ->where('begun_at', '<', $this->now() - self::KEPT)
                ->limit(self::TOLD)
                ->pluck('token');
            foreach ($old as $token) {
                $this->db->table(self::ROWS)->where('run', $token)->delete();
                $this->db->table(self::RUNS)->where('token', $token)->delete();
            }
            $count += count($old);
        } while ($old !== []);
        return $count;
    }

    /**
     * How far a run is, for whoever began it; null for anyone else, and when there is none.
     *
     * @param \Closure(Spot, list<string>): list<string> $hides Which of the rows are not theirs to see any more. It
     *     throws when they may not even see where it was begun.
     * @return array<string, mixed>|null
     */
    public function told(string $id, Person $person, \Closure $hides): ?array
    {
        $run = $this->db->table(self::RUNS)->where('token', $id)->where('person', $person->id)->first();
        if ($run === null) {
            return null;
        }
        $counts = [];
        foreach ($this->db
            ->table(self::ROWS)
            ->select('state')
            ->selectRaw('count(*) as number')
            ->where('run', $id)
            ->groupBy('state')
            ->get() as $row) {
            $counts[(string) $row['state']] = (int) $row['number'];
        }
        $failures = $counts[self::FAILED] ?? 0;
        $failed = $failures === 0
            ? []
            : $this->db
                ->table(self::ROWS)
                ->where('run', $id)
                ->where('state', self::FAILED)
                ->orderBy('place')
                ->limit(self::TOLD)
                ->get();
        $hidden = $hides(
            Spot::of(json_decode((string) $run['spot'], true, flags: JSON_THROW_ON_ERROR)),
            array_values(array_filter(array_column($failed, 'row_key'), is_string(...))),
        );
        $total = array_sum($counts);
        $done = $failures + ($counts[self::DONE] ?? 0);
        return [
            'title' => (string) $run['title'],
            'total' => $total,
            'done' => $done,
            'failures' => $failures,
            'failed' => array_map(static fn(array $row): array => (
                in_array($row['row_key'], $hidden, true)
                    ? ['key' => '', 'title' => 'A row', 'message' => 'It is not yours to see any more.']
                    : [
                        'key' => (string) $row['row_key'],
                        'title' => (string) $row['title'],
                        'message' => (string) $row['message'],
                    ]
            ), $failed),
            'ended' => $done === $total,
        ];
    }

    /**
     * What a job is to do; null when it is nothing any more.
     *
     * @return array{person: string, spot: array<string, string>, sent: array<string, mixed>|null, key: string|null}|null
     */
    public function task(string $id, int $place): ?array
    {
        $run = $this->db->table(self::RUNS)->where('token', $id)->first();
        $row = $this->row($id, $place)->whereIn('state', [self::WAITING, self::RUNNING])->first();
        if ($run === null || $row === null) {
            return null;
        }
        return [
            'person' => (string) $run['person'],
            'spot' => json_decode((string) $run['spot'], true, flags: JSON_THROW_ON_ERROR),
            'sent' => $run['sent'] === null
                ? null
                : json_decode((string) $run['sent'], true, flags: JSON_THROW_ON_ERROR),
            'key' => $row['row_key'] === null ? null : (string) $row['row_key'],
        ];
    }

    /**
     * Takes a row, so that no other does it too, and gives which try it is; null when it is not to be done.
     *
     * One that is taken already is one whose worker died or was held up, as the queue gives a job to another only then.
     * It may be half done. So it is done again only where that does no harm, and otherwise it failed, and says so.
     */
    public function take(string $id, int $place, int $tries): ?int
    {
        $begun = (int) ($this->row($id, $place)->first()['tries'] ?? 0);
        $at = fn(): Query => $this->row($id, $place)->where('tries', $begun);
        if ($at()->where('state', self::WAITING)->update(['state' => self::RUNNING, 'tries' => $begun + 1]) === 1) {
            return $begun + 1;
        }
        if ($begun >= $tries) {
            $at()
                ->where('state', self::RUNNING)
                ->update([
                    'state' => self::FAILED,
                    'message' => 'It was cut short, and may be half done. Look at it before you try again.',
                ]);
            return null;
        }
        return $at()->where('state', self::RUNNING)->update(['tries' => $begun + 1]) === 1 ? $begun + 1 : null;
    }

    /**
     * Lets a row wait to be tried once more, unless another worker has it by now.
     */
    public function putBack(string $id, int $place, int $turn): bool
    {
        return $this
            ->row($id, $place)
            ->where('tries', $turn)
            ->where('state', self::RUNNING)
            ->update(['state' => self::WAITING]) === 1;
    }

    /**
     * @param int $turn Which try it was. Of one that another began meanwhile the end is not told.
     * @param string|null $why Why it could not be done; null when it was.
     */
    public function ended(string $id, int $place, int $turn, ?string $why): void
    {
        $this
            ->row($id, $place)
            ->where('tries', $turn)
            ->update([
                'state' => $why === null ? self::DONE : self::FAILED,
                'message' => $why === null ? null : mb_substr($why, 0, 1_000),
            ]);
    }

    private function row(string $id, int $place): Query
    {
        return $this->db->table(self::ROWS)->where('run', $id)->where('place', $place);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
