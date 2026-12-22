<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Database\Database;

/**
 * What players' games take.
 */
final readonly class Storage
{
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
