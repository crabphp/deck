<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Database\Database;
use Crab\Contracts\Database\Query;
use Crab\Tide\ModelQuery;

/**
 * What players' games take.
 */
final readonly class Storage
{
    /**
     * What a player's games take, as the database works it out.
     */
    public const string OF_A_PLAYER = '(select coalesce(sum(games.size), 0) from games where games.player_id = players.id)';

    public function __construct(
        private Database $db,
    ) {}

    /**
     * @param list<int> $players
     * @return array<int, int> Bytes, by the player's id.
     */
    public function used(array $players): array
    {
        $used = array_fill_keys($players, 0);
        $rows = $this->db
            ->table('games')
            ->select('player_id')
            ->selectRaw('sum(size) as used')
            ->whereIn('player_id', $players)
            ->groupBy('player_id')
            ->get();
        foreach ($rows as $row) {
            $used[(int) $row['player_id']] = (int) $row['used'];
        }
        return $used;
    }

    /**
     * What each of these players played last.
     *
     * @param list<int> $players
     * @return array<int, array{title: string, system: string}> By the player's id. One without games is left out.
     */
    public function last(array $players): array
    {
        $last = [];
        // The last one of each player overwrites those before it.
        foreach ($this->db
            ->table('games')
            ->select('player_id', 'title', 'system')
            ->whereIn('player_id', $players)
            ->orderBy('played_at')
            ->orderBy('id')
            ->get() as $row) {
            $last[(int) $row['player_id']] = ['title' => (string) $row['title'], 'system' => (string) $row['system']];
        }
        return $last;
    }

    /**
     * How many tickets of these players wait for an answer.
     *
     * @param list<int> $players
     * @return array<int, int>
     */
    public function openTickets(array $players): array
    {
        $open = array_fill_keys($players, 0);
        foreach ($this->db
            ->table('tickets')
            ->select('player_id')
            ->selectRaw('count(*) as number')
            ->whereIn('player_id', $players)
            ->where('is_open', true)
            ->groupBy('player_id')
            ->get() as $row) {
            $open[(int) $row['player_id']] = (int) $row['number'];
        }
        return $open;
    }

    /**
     * What the games of all these players are together.
     *
     * @return array<string, string>
     */
    public function total(ModelQuery $players): array
    {
        $row = $this->db
            ->table('games')
            ->selectRaw('count(*) as number, coalesce(sum(size), 0) as size')
            ->whereIn('player_id', $players->select('id')->builder())
            ->first();
        return [
            'games' => number_format((int) ($row['number'] ?? 0)),
            'stored' => self::written((int) ($row['size'] ?? 0)),
        ];
    }

    /**
     * The players whose games take so many bytes, and less than so many others.
     */
    public function between(int $from, int $to): Query
    {
        return $this->db
            ->table('players')
            ->select('id')
            ->whereRaw(self::OF_A_PLAYER . ' >= ? and ' . self::OF_A_PLAYER . ' < ?', [$from, $to]);
    }

    /**
     * Bytes as people say them.
     */
    public static function written(int $bytes): string
    {
        $gigabytes = $bytes / 1_073_741_824;
        return $gigabytes >= 1 ? number_format($gigabytes) . ' GB' : number_format($bytes / 1_048_576) . ' MB';
    }

    /**
     * @return list<array{system: string, games: int, size: int, last: \DateTimeImmutable|null}>
     */
    public function bySystem(int $player): array
    {
        $rows = $this->db
            ->table('games')
            ->select('system')
            ->selectRaw('count(*) as games, sum(size) as size, max(played_at) as last')
            ->where('player_id', $player)
            ->groupBy('system')
            ->orderBy('system')
            ->get();
        return array_map(static fn(array $row): array => [
            'system' => Models\System::from($row['system'])->label(),
            'games' => (int) $row['games'],
            'size' => (int) $row['size'],
            'last' => $row['last'] === null ? null : new \DateTimeImmutable($row['last']),
        ], $rows);
    }
}
