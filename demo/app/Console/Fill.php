<?php

declare(strict_types=1);

namespace Demo\Console;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Console\Command;
use Crab\Contracts\Console\Input;
use Crab\Contracts\Console\Output;
use Crab\Contracts\Database\Connection;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Database\Migrator;
use Demo\Models\Kind;
use Demo\Slug;

/**
 * Makes the demo's tables again and fills them. The rows are made up, and
 * the same each time but for their dates, which count back from today.
 */
final class Fill implements Command
{
    private const int PLAYERS = 2_000;
    private const int GAMES = 10_000;
    private const int SAVES = 5_000;
    private const int TICKETS = 600;
    private const int NEWS = 40;
    private const int CATALOGUE = 30;
    private const int AT_ONCE = 500;

    private const array FIRST = [
        'Ada',
        'Bao',
        'Chi',
        'Dao',
        'Eli',
        'Fay',
        'Gus',
        'Hana',
        'Ivo',
        'Jun',
        'Kai',
        'Linh',
        'Mia',
        'Nam',
        'Ola',
        'Pia',
        'Quyen',
        'Rui',
        'Sam',
        'Tara',
    ];
    private const array LAST = [
        'Abe',
        'Bell',
        'Cruz',
        'Dinh',
        'Engel',
        'Fox',
        'Garcia',
        'Ho',
        'Ito',
        'Jansen',
        'Khan',
        'Lopez',
        'Moreau',
        'Nguyen',
        'Okafor',
        'Park',
        'Reyes',
        'Silva',
        'Tran',
        'Weiss',
    ];
    private const array ADJECTIVES = [
        'Amber',
        'Broken',
        'Crimson',
        'Distant',
        'Electric',
        'Final',
        'Hidden',
        'Lunar',
        'Midnight',
        'Silent',
        'Super',
        'Turbo',
    ];
    private const array NOUNS = [
        'Circuit',
        'Dungeon',
        'Empire',
        'Galaxy',
        'Harbor',
        'Knights',
        'Legends',
        'Orchard',
        'Racers',
        'Tactics',
        'Tower',
        'Voyage',
    ];
    private const array TAGS = ['Adventure', 'Calm', 'Puzzle', 'Race', 'Shooter', 'Two players'];
    private const array SYSTEMS = ['nes', 'snes', 'gb', 'gba', 'n64', 'psx'];

    private const int DAYS = 730;

    /**
     * How often games of each system are opened on a day, how much of that on each day of the week, from Monday, and in
     * each hour.
     */
    private const array PLAYS = ['psx' => 310, 'gba' => 265, 'snes' => 170, 'n64' => 96, 'gb' => 74, 'nes' => 61];
    private const array WEEK = [0.86, 0.84, 0.9, 0.94, 1.12, 1.38, 1.32];
    private const array HOURS = [
        30,
        22,
        15,
        9,
        6,
        7,
        11,
        18,
        26,
        32,
        36,
        41,
        46,
        45,
        44,
        48,
        57,
        70,
        86,
        97,
        100,
        92,
        71,
        48,
    ];

    /**
     * Names that are not like the others, by the player's id: what a table must hold too.
     */
    private const array NAMES = [
        2 => '山田 太郎',
        4 => 'Nguyễn Thị Quỳnh Như 🎮',
        5 => 'Maximiliane-Theodora von Hohenstein-Wittgenstein zu Altenburg und Castelbajac-Montesquiou the Third',
        6 => 'O\'Brien <script>alert(1)</script>',
        8 => '👾👾👾',
        9 => 'ليلى حداد',
        10 => '100%_real',
        11 => 'eve',
    ];
    private const array TITLES = [
        3 => 'ひみつの塔と星の海',
        5 => 'The Extraordinarily Long and Winding Adventures of Captain Comet and the Seven Lost Lighthouses: Director\'s Cut',
        8 => 'Pokémen & Friends™ 🎲',
    ];

    private int $players = self::PLAYERS;
    private int $games = self::GAMES;

    public function __construct(
        private readonly Database $db,
        private readonly Migrator $migrator,
        private readonly Clock $clock,
    ) {}

    public function description(): string
    {
        return 'Make the demo\'s tables again and fill them with made-up rows';
    }

    public function handle(Input $input, Output $output): int
    {
        $this->migrator->fresh();
        $this->rows();
        $output->line(sprintf(
            '%d players, %d games, %d saves, %d tickets and %d news posts. Now: php demo/cua start, and open http://127.0.0.1:8099/admin. Sign in as admin or support, with "password".',
            self::PLAYERS,
            self::GAMES,
            self::SAVES,
            self::TICKETS,
            self::NEWS,
        ));
        return 0;
    }

    /**
     * Fills the tables, which are there and empty.
     *
     * @param int $of One row in so many, for a test that has no use for them all.
     */
    public function rows(int $of = 1): void
    {
        mt_srand(20_261_222);
        $this->players = intdiv(self::PLAYERS, $of);
        $this->games = intdiv(self::GAMES, $of);
        $this->db->transaction(function (Connection $db) use ($of): void {
            $this->many($db, 'players', $this->players, $this->player(...));
            $this->many($db, 'games', $this->games, $this->game(...));
            $this->many($db, 'saves', intdiv(self::SAVES, $of), $this->save(...));
            $this->many($db, 'tickets', intdiv(self::TICKETS, $of), $this->ticket(...));
            $this->many($db, 'news', self::NEWS, $this->news(...));
            $this->many($db, 'tags', count(self::TAGS), static fn(int $id): array => [
                'id' => $id,
                'name' => self::TAGS[$id - 1],
            ]);
            $this->many($db, 'catalogue', self::CATALOGUE, $this->entry(...));
            $this->many($db, 'releases', self::CATALOGUE * 2, static fn(int $id): array => [
                'id' => $id,
                'entry_id' => intdiv($id + 1, 2),
                'version' => ($id % 2) === 1 ? '1.0' : '1.1',
                'sha1' => sha1("release {$id}"),
                'released_on' => ($id % 3) === 0 ? null : (1990 + ($id % 12)) . '-0' . (1 + ($id % 9)) . '-14 00:00:00',
            ]);
            $this->many($db, 'entry_tag', self::CATALOGUE, static fn(int $id): array => [
                'entry_id' => $id,
                'tag_id' => 1 + ($id % count(self::TAGS)),
            ]);
            // Last, so that what is made up of them changes nothing of the others.
            $this->replies($db);
            $this->plays($db, $of);
        });
    }

    /**
     * @param \Closure(int): array<string, mixed> $row
     */
    private function many(Connection $db, string $table, int $count, \Closure $row): void
    {
        foreach (array_chunk(range(1, $count), self::AT_ONCE) as $numbers) {
            $db->table($table)->insertMany(array_map($row, $numbers));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function player(int $id): array
    {
        $made = self::one(self::FIRST) . ' ' . self::one(self::LAST);
        $name = self::NAMES[$id] ?? $made;
        $banned = ($id % 40) === 3;
        return [
            'id' => $id,
            'created_at' => $this->ago(900),
            'name' => $name,
            'email' => Slug::of($made) . "-{$id}@example.com",
            'plan' => ['free', 'free', 'free', 'plus', 'pro'][mt_rand(0, 4)],
            'avatar' => ($id % 7) === 0 ? null : '/avatars/' . (($id * 7) % 48) . '.svg',
            'is_verified' => mt_rand(0, 3) > 0,
            'bio' => ($id % 3) === 0
                ? null
                : 'Plays '
                . self::gameTitle()
                . " most evenings.\nCollects cartridges of the "
                . strtoupper(self::one(self::SYSTEMS))
                . ' and writes about each one, with notes on the prints, the boxes and where every copy was found over the years.',
            'website' => ($id % 5) === 0 ? "https://example.com/{$id}" : null,
            'settings' => json_encode([
                'volume' => mt_rand(0, 100),
                'scale' => 'integer',
                'pads' => [['port' => 1, 'kind' => 'usb']],
            ], JSON_THROW_ON_ERROR),
            'token' => hash('sha256', "token {$id}"),
            'favourite_id' => ($id % 6) === 0 ? null : mt_rand(1, $this->games),
            'seen_at' => ($id % 25) === 0 ? null : $this->ago(60),
            'banned_at' => $banned ? $this->ago(30) : null,
            'ban_reason' => $banned ? 'Sold copies of other people\'s games.' : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function game(int $id): array
    {
        return [
            'id' => $id,
            'created_at' => $this->ago(700),
            // The first has many, for a list on a page, and those after so many have none.
            'player_id' => ($id % 300) === 0 ? 1 : mt_rand(1, (int) ($this->players * 0.9)),
            'title' => self::TITLES[$id] ?? self::gameTitle(),
            'system' => self::one(self::SYSTEMS),
            'sha1' => sha1("game {$id}"),
            'size' => mt_rand(32, 700_000) * 1_024,
            'played_at' => ($id % 4) === 0 ? null : $this->ago(200),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function save(int $id): array
    {
        return [
            'id' => $id,
            'created_at' => $this->ago(400),
            'game_id' => ($id % 200) === 0 ? 7 : mt_rand(1, $this->games),
            'player_id' => mt_rand(1, $this->players),
            'note' => ($id % 3) === 0 ? 'Before the ' . strtolower(self::one(self::NOUNS)) : null,
            'slot' => mt_rand(1, 9),
            'kind' => mt_rand(0, 2) === 0 ? 'by_hand' : 'automatic',
            'is_favourite' => mt_rand(0, 9) === 0,
            'state' => json_encode(['level' => mt_rand(1, 40), 'lives' => mt_rand(0, 5)], JSON_THROW_ON_ERROR),
            'path' => 'saves/' . sha1("save {$id}"),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ticket(int $id): array
    {
        return [
            'id' => $id,
            'created_at' => $this->ago(300),
            'player_id' => ($id % 100) === 0 ? 1 : mt_rand(1, $this->players),
            'subject' => ['My save is gone', 'Sound stops after a while', 'Cannot sign in', 'A refund, please'][mt_rand(
                0,
                3,
            )],
            'body' => 'It happened twice this week, on ' . self::gameTitle() . '. What can I do?',
            'priority' => [0, 1, 1, 1, 2][mt_rand(0, 4)],
            'is_open' => mt_rand(0, 2) === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function news(int $id): array
    {
        $kind = Kind::cases()[$id % 3];
        $title = self::gameTitle() . ', part ' . $id;
        $published = ($id % 4) !== 0;
        return [
            'id' => $id,
            'created_at' => $this->ago(300),
            'title' => $title,
            'slug' => Slug::of($title),
            'kind' => $kind->value,
            'section' => (string) array_key_first($kind->sections()),
            'summary' => $published ? 'What changed, and what comes next.' : null,
            'body' => $published
                ? "## What changed\n\n- faster *saves*\n- a [new page](https://example.com) for help"
                : null,
            'author' => 'Ada Admin',
            'is_published' => $published,
            'published_at' => match (true) {
                !$published => null,
                ($id % 10) === 1 => $this->clock->now()->modify("+{$id} days")->format('Y-m-d H:i:s'),
                default => $this->ago(300),
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $id): array
    {
        $name = self::ADJECTIVES[$id % 12] . ' ' . self::NOUNS[intdiv($id, 12) % 12] . ($id > 11 ? " {$id}" : '');
        return [
            'id' => $id,
            'created_at' => $this->ago(700),
            'name' => $name,
            'slug' => Slug::of($name),
            'system' => self::SYSTEMS[$id % 6],
            'about' => ($id % 4) === 0
                ? null
                : "A game of **{$name}**:\n\n- one or two players\n- saves to the cartridge",
            'player_id' => ($id % 3) === 0 ? null : mt_rand(1, $this->players),
        ];
    }

    /**
     * An answer to each ticket that is closed, and to a few that are open.
     */
    private function replies(Connection $db): void
    {
        $answered = array_filter(
            $db->table('tickets')->select('id', 'created_at', 'is_open')->orderBy('id')->get(),
            static fn(array $ticket): bool => !$ticket['is_open'] || ((int) $ticket['id'] % 6) === 0,
        );
        foreach (array_chunk($answered, self::AT_ONCE) as $some) {
            $db->table('replies')->insertMany(array_map(static fn(array $ticket): array => [
                'ticket_id' => $ticket['id'],
                'created_at' => new \DateTimeImmutable((string) $ticket['created_at'])
                    ->modify('+' . (20 + ((int) $ticket['id'] % 40)) . ' seconds')
                    ->format('Y-m-d H:i:s'),
                'staff' => ((int) $ticket['id'] % 3) === 0 ? 'Sam Support' : 'Ada Admin',
                'body' => 'Thanks for writing. I could see it happen here, and a fix went out today. Could you try once more?',
            ], $some));
        }
    }

    /**
     * How often games were opened: more in the evening and at weekends, and more as time went by.
     */
    private function plays(Connection $db, int $of): void
    {
        $days = intdiv(self::DAYS, $of);
        $rows = [];
        for ($ago = $days; $ago >= 0; $ago--) {
            $day = $this->clock->now()->modify("-{$ago} days");
            $grown = 0.3 + (0.7 * (1 - ($ago / max(1, $days))));
            foreach (self::PLAYS as $system => $often) {
                $rows[] = [
                    'day' => $day->format('Y-m-d'),
                    'system' => $system,
                    'number' => (int) round(
                        $often * $grown * self::WEEK[(int) $day->format('N') - 1] * (0.9 + (mt_rand(0, 200) / 1_000)),
                    ),
                ];
            }
        }
        foreach (array_chunk($rows, self::AT_ONCE) as $some) {
            $db->table('plays')->insertMany($some);
        }
        $hours = [];
        foreach (self::WEEK as $weekday => $often) {
            foreach (self::HOURS as $hour => $share) {
                $isLazy = $weekday > 4 && $hour > 9 && $hour < 18;
                $hours[] = [
                    'weekday' => $weekday,
                    'hour' => $hour,
                    'number' => (int) round($share * $often * ($isLazy ? 1.5 : 1) * (9 + (mt_rand(0, 200) / 100))),
                ];
            }
        }
        $db->table('play_hours')->insertMany($hours);
    }

    private function ago(int $days): string
    {
        return $this->clock
            ->now()
            ->modify('-' . mt_rand(60, $days * 86_400) . ' seconds')
            ->format('Y-m-d H:i:s');
    }

    private static function gameTitle(): string
    {
        return self::one(self::ADJECTIVES) . ' ' . self::one(self::NOUNS);
    }

    /**
     * @param non-empty-list<string> $of
     */
    private static function one(array $of): string
    {
        return $of[mt_rand(0, count($of) - 1)];
    }
}
