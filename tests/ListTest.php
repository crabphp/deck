<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Panel;
use Crab\Deck\Resource;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Table;
use Crab\Deck\Tests\Support\DemoTestCase;
use Demo\Models\Player;
use Demo\Models\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The demo's lists, on each database there is to try.
 */
final class ListTest extends DemoTestCase
{
    /**
     * What each sort orders by, as the database says it.
     */
    private const array SORTS = [
        'players' => [
            'name' => 'name',
            'plan' => 'plan',
            'status' => '(case when banned_at is not null then 0 when is_verified then 2 else 1 end)',
            'games_count' => '(select count(*) from games where games.player_id = players.id)',
            'storage' => '(select coalesce(sum(size), 0) from games where games.player_id = players.id)',
            'seen_at' => 'seen_at',
            'created_at' => 'created_at',
            'id' => 'id',
        ],
        'games' => [
            'title' => 'title',
            'system' => '`system`',
            'player.name' => '(select name from players where players.id = games.player_id)',
            'size' => 'size',
            'created_at' => 'created_at',
            'played_at' => 'played_at',
            'saves_count' => '(select count(*) from saves where saves.game_id = games.id)',
        ],
        'tickets' => [
            'player.name' => '(select name from players where players.id = tickets.player_id)',
            'priority' => 'priority',
            'replies_count' => '(select count(*) from replies where replies.ticket_id = tickets.id)',
            'created_at' => 'created_at',
        ],
        'news' => ['title' => 'title', 'kind' => 'kind', 'published_at' => 'published_at'],
        'saves' => [
            'id' => 'id',
            'game.title' => '(select title from games where games.id = saves.game_id)',
            'player.name' => '(select name from players where players.id = saves.player_id)',
            'note' => 'note',
            'slot' => 'slot',
            'kind' => 'kind',
            'is_favourite' => 'is_favourite',
            'created_at' => 'created_at',
        ],
    ];

    #[DataProvider('drivers')]
    public function testEveryRowIsOnOnePageAndInOrderByEverySortBothWays(string $driver): void
    {
        $this->start($driver, 10);
        $admin = $this->as('admin');
        foreach (self::SORTS as $list => $sorts) {
            $sortable = array_column(
                array_filter(
                    $admin->get("/admin/api/r/{$list}")->json('columns'),
                    static fn(array $column): bool => isset($column['sortable']),
                ),
                'name',
            );
            self::assertSame(array_keys($sorts), array_values($sortable), "Every sort of {$list} is tried here.");
            // Tickets are first those that are open.
            $all = $list === 'tickets' ? '&filter[status]=' : '';
            foreach ($sorts as $sort => $sql) {
                foreach (['' => 'asc', '-' => 'desc'] as $sign => $direction) {
                    $expected = array_map(
                        strval(...),
                        array_column(
                            $this->db->select("select id from {$list} order by {$sql} {$direction}, id {$direction}"),
                            'id',
                        ),
                    );
                    [$keys, $pages] = $this->all($admin, "/admin/api/r/{$list}?sort={$sign}{$sort}{$all}");
                    self::assertSame($expected, $keys, "{$list} by {$sign}{$sort}");
                    self::assertGreaterThan(1, $pages);
                }
            }
        }
    }

    #[DataProvider('drivers')]
    public function testARelatedListIsPagedLikeAnyOther(string $driver): void
    {
        $this->start($driver);
        $this->db->execute('update games set player_id = 3 where id % 4 = 0');
        $admin = $this->as('admin');
        foreach (['title', '-size', 'played_at', '-played_at'] as $sort) {
            $falling = str_starts_with($sort, '-') ? 'desc' : 'asc';
            $column = ltrim($sort, '-');
            $expected = $this->db->select(
                "select id from games where player_id = 3 order by {$column} {$falling}, id {$falling}",
            );
            [$keys] = $this->all($admin, "/admin/api/part?resource=players&key=3&id=3.1&sort={$sort}");
            self::assertSame(array_map(strval(...), array_column($expected, 'id')), $keys);
        }
    }

    #[DataProvider('drivers')]
    public function testRowsThatComeAndGoMoveNothing(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $first = $admin->get('/admin/api/r/players?sort=name');
        $keys = array_column($first->json('rows'), 'key');
        [$all] = $this->all($admin, '/admin/api/r/players?sort=name');
        // The very row the next page goes on from is gone, and another came before it.
        $this->db->execute('delete from players where id = ?', [(int) $keys[49]]);
        $this->db->execute("update players set name = 'AAA' where id = ?", [(int) $keys[3]]);
        $second = $admin->get('/admin/api/r/players?sort=name&after=' . $first->json('next'));
        self::assertSame(array_slice($all, 50, 50), array_column($second->json('rows'), 'key'));
    }

    #[DataProvider('drivers')]
    public function testASearchFindsWhatWasWrittenAndNothingElse(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $names = static fn(string $q): array => array_map(
            static fn(array $row): string => $row['cells'][0]['text'],
            $admin->get('/admin/api/r/players', ['q' => $q, 'sort' => 'id'])->assertStatus(200)->json('rows'),
        );
        self::assertSame(['山田 太郎'], $names('太郎'));
        self::assertSame(['山田 太郎'], $names('  太郎   山田 '));
        self::assertSame(['Nguyễn Thị Quỳnh Như 🎮'], $names('quỳnh'));
        self::assertSame(['Nguyễn Thị Quỳnh Như 🎮'], $names('🎮'));
        // What a pattern takes for anything is only itself.
        self::assertSame(['100%_real'], $names('%'));
        self::assertSame(['100%_real'], $names('0%_r'));
        self::assertSame([], $names('!'));
        self::assertSame([], $names('\\'));
        self::assertSame([], $names("' or 1=1 --"));
        self::assertSame(['O\'Brien <script>alert(1)</script>'], $names('o\'brien'));
        // A number is a player's own, or in an address; one that belongs to nobody finds nobody.
        self::assertContains('山田 太郎', $names('2'));
        self::assertSame([], $names('99999'));
        // Every word somewhere, not all in one column.
        $email = $admin->get('/admin/api/r/players/12')->json('head.under.text');
        $name = $admin->get('/admin/api/r/players/12')->json('title');
        self::assertSame([$name], $names(strtok($name, ' ') . " {$email}"));
        // A related model's column, with the list in another's order.
        $games = $admin->get('/admin/api/r/games', ['q' => 'silva', 'sort' => 'saves_count'])->json('rows');
        self::assertNotSame([], $games);
        foreach ($games as $game) {
            self::assertStringContainsString('Silva', $game['cells'][2]['text']);
        }
    }

    #[DataProvider('drivers')]
    public function testFiltersNarrowTogetherAndTheDefaultCanBeTakenOff(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $total = fn(string $where): int => (int) (
            $this->db->first("select count(*) as n from players where {$where}")['n'] ?? -1
        );
        foreach ([
            'filter[plan]=pro' => "plan = 'pro'",
            'filter[plan]=plus,pro' => "plan in ('plus', 'pro')",
            'filter[plan]=pro&filter[status]=verified' => "plan = 'pro' and banned_at is null and is_verified = 1",
            'filter[status]=unverified' => 'banned_at is null and is_verified = 0',
            'filter[status]=banned' => 'banned_at is not null',
            'filter[status]=banned,unverified' => 'banned_at is not null or is_verified = 0',
            'filter[seen]=never' => 'seen_at is null',
            'filter[seen]=day,week,month,older,never' => '1 = 1',
            'filter[storage]=none' => 'not exists (select 1 from games where games.player_id = players.id)',
            'filter[storage]=&filter[plan]=' => '1 = 1',
        ] as $address => $where) {
            $answer = $admin->get("/admin/api/r/players?{$address}")->assertStatus(200);
            self::assertSame($total($where), $answer->json('total'), $address);
            self::assertGreaterThan(0, $answer->json('total'), $address);
        }
        $open = $admin->get('/admin/api/r/tickets');
        $every = $admin->get('/admin/api/r/tickets?filter[status]=');
        self::assertSame(['open', 'open'], [$open->json('filters.0.value'), $open->json('filters.0.default')]);
        self::assertNull($every->json('filters.0.value'));
        self::assertSame(30, $every->json('total'));
        self::assertLessThan(30, $open->json('total'));
        $states = [];
        foreach (['draft', 'scheduled', 'published'] as $state) {
            [$keys] = $this->all($admin, "/admin/api/r/news?filter[state]={$state}");
            self::assertNotSame([], $keys);
            $states = [...$states, ...$keys];
        }
        self::assertCount(40, array_unique($states));
        self::assertCount(40, $states);
    }

    #[DataProvider('drivers')]
    public function testACursorThatWasMadeUpIsRefusedAndNoneFailsInTheDatabase(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $sign = static fn(string $list, mixed ...$parts): string => rtrim(
            strtr(
                base64_encode((string) json_encode([
                    hash('crc32b', $list),
                    ...$parts,
                ])),
                '+/',
                '-_',
            ),
            '=',
        );
        $names = $admin->get('/admin/api/r/players?sort=name')->json('next');
        foreach ([
            'nothing',
            '%00',
            '***',
            base64_encode('null'),
            base64_encode('[[[[[]]]]]'),
            // Of another order, and of another list.
            $names,
            $sign('players -seen_at'),
            $sign('players -seen_at', 'yesterday', 1),
            $sign('players -seen_at', '2026-02-30 10:00:00', 1),
            $sign('players -seen_at', "2026-01-01' or 1=1", 1),
            $sign('players -seen_at', ['a'], 1),
            $sign('players -seen_at', '2026-01-01 10:00:00', '1 or 1=1'),
            $sign('players -seen_at', '2026-01-01 10:00:00', null),
        ] as $cursor) {
            $this->statements->exchangeArray([]);
            $answer = $admin->get("/admin/api/r/players?after={$cursor}");
            self::assertSame(422, $answer->status, $cursor);
            self::assertStringNotContainsString('order by `players`', implode("\n", (array) $this->statements));
        }
        // Where the database works out what is sorted by, only the database could say what fits; it finds what it finds.
        foreach (['abc', 1.5, '2026-01-01', null, -1] as $value) {
            $admin->get(
                '/admin/api/r/players?sort=-storage&after=' . $sign('players -storage', $value, 1),
            )->assertStatus(200);
        }
    }

    public function testUnknownNamesAreRefusedAndReachNoStatement(): void
    {
        $this->start();
        $admin = $this->as('admin');
        foreach ([
            'r/players?sort=token',
            'r/players?sort=email',
            'r/players?sort=-',
            'r/players?sort=--name',
            'r/players?sort=name%20desc',
            'r/players?sort[]=name',
            'r/players?filter[token]=x',
            'r/players?filter[plan]=gold',
            'r/players?filter[plan][]=pro',
            'r/players?filter[status]=1',
            'r/players?filter[plan]=pro,gold',
            'r/players?filter[plan]=pro,pro',
            'r/players?filter[plan]=pro,',
            'r/tickets?filter[status]=open,closed',
            'r/tickets?filter[answered]=1',
            'counts/players?of=token',
            'counts/players?of[]=plan',
            'counts/players?filter[token]=x',
            'r/players?filter=pro',
            'r/players?page=2',
            'r/players?q[]=a',
            'r/players?q=%FF',
            'r/players?q=' . str_repeat('a', 201),
            'r/tickets?filter[priority]=7',
            'part?resource=players&key=1&id=3.0&sort=system',
            'part?resource=players&key=1&id=3.0&q=a',
            'part?resource=players&key=1',
            'part?resource=players&key=1&id[]=3',
            'part?resource=players&key=1&id=3.1&sort=sha1',
        ] as $address) {
            $this->statements->exchangeArray([]);
            $answer = $admin->get("/admin/api/{$address}");
            self::assertSame(422, $answer->status, $address);
            // A part's own page is read first, to know that it is there.
            $rows = array_filter(
                (array) $this->statements,
                static fn(string $sql): bool => preg_match('/order by .* limit/', $sql) === 1,
            );
            self::assertSame([], $rows, $address);
        }
        foreach ([
            'part?resource=players&key=1&id=0',
            'part?resource=players&key=1&id=99',
            'part?resource=players&key=1&id=1.0',
            'part?resource=players&key=1&id=3',
            'part?resource=players&key=1&id=3.1.0',
            'counts/none',
            'part?resource=players&key=1&id=1.',
            'part?resource=players&key=1&id=',
            'part?resource=players&key=1&id=3%20',
            'part?resource=players&key=99999&id=3.1',
            'part?resource=welcome&key=1&id=3',
            'r/players/01',
            'r/players/1e0',
            'r/players/%2B1',
        ] as $address) {
            self::assertSame(404, $admin->get("/admin/api/{$address}")->status, $address);
        }
    }

    #[DataProvider('drivers')]
    public function testALongTextIsSortedByWithoutBeingInTheAddress(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $this->app->container->instance(Panel::class, Panel::describe('Test', [Letters::class], $this->app->container));
        $long = str_repeat('long ', 2_000);
        $this->db->execute('update tickets set body = ? where id % 3 = 0', [$long]);
        $this->db->execute('update tickets set body = ? where id % 3 = 1', ["{$long}and more"]);
        foreach (['body', '-body'] as $sort) {
            $falling = $sort === 'body' ? 'asc' : 'desc';
            $expected = $this->db->select("select id from tickets order by body {$falling}, id {$falling}");
            [$keys] = $this->all($admin, "/admin/api/r/letters?sort={$sort}");
            self::assertSame(array_map(strval(...), array_column($expected, 'id')), $keys);
        }
        $first = $admin->get('/admin/api/r/letters?sort=-body');
        self::assertLessThan(200, strlen((string) $first->json('next')));
        $last = (int) $first->json('rows.6.key');
        $this->db->execute('delete from tickets where id = ?', [$last]);
        $admin->get('/admin/api/r/letters?sort=-body&after=' . $first->json('next'))->assertStatus(422);
    }

    /**
     * What only an expression says: a fraction, which SQLite would compare as text, a date, and nothing at all.
     */
    #[DataProvider('drivers')]
    public function testAnExpressionThatIsAFractionADateOrNothingIsPagedToo(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $this->app->container->instance(Panel::class, Panel::describe(
            'Test',
            [Averages::class],
            $this->app->container,
        ));
        foreach (['average' => Averages::AVERAGE, 'latest' => Averages::LATEST] as $sort => $sql) {
            foreach (['' => 'asc', '-' => 'desc'] as $sign => $direction) {
                $expected = $this->db->select("select id from players order by {$sql} {$direction}, id {$direction}");
                [$keys] = $this->all($admin, "/admin/api/r/averages?sort={$sign}{$sort}");
                self::assertSame(array_map(strval(...), array_column($expected, 'id')), $keys, "{$sign}{$sort}");
            }
            foreach (['abc', '2026-02-30', 1.5, 'x\' or 1=1', null] as $value) {
                $cursor = base64_encode((string) json_encode([hash('crc32b', "averages {$sort}"), $value, 1]));
                $status = $admin->get('/admin/api/r/averages', ['sort' => $sort, 'after' => $cursor])->status;
                self::assertContains($status, [200, 422], "{$sort} after " . json_encode($value));
            }
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function counted(): iterable
    {
        // The session, then the rows, then each relation, computed value, count and page of keys.
        yield 'players: rows, storage, last games, open tickets, how many, sums' => ['r/players', 1 + 6];
        yield 'players by what is computed: and the keys' => ['r/players?sort=-storage', 1 + 7];
        yield 'games: rows, players, whether many own them, how many, sums' => ['r/games', 1 + 5];
        yield 'games by their player: and the keys' => ['r/games?sort=player.name&q=a', 1 + 6];
        yield 'tickets: rows, players, how many, sums' => ['r/tickets', 1 + 4];
        yield 'news: rows' => ['r/news', 1 + 1];
        yield 'saves: rows, games, players' => ['r/saves', 1 + 3];
        yield 'a player: the row, a favourite, storage, open tickets' => ['r/players/1', 1 + 4];
        yield 'a player\'s games: the row, a favourite, the games, whether many own them' => [
            'part?resource=players&key=1&id=3.1',
            1 + 4,
        ];
    }

    #[DataProvider('counted')]
    public function testAListAsksTheDatabaseAsOftenForManyRowsAsForOne(string $address, int $statements): void
    {
        $this->start();
        $admin = $this->as('admin');
        $admin->get("/admin/api/{$address}")->assertStatus(200);
        self::assertCount($statements, $this->statements, implode("\n", (array) $this->statements));
    }

    public function testSupportLearnsNothingOfGames(): void
    {
        $this->start();
        $support = $this->as('support');
        $admin = $this->as('admin');
        self::assertSame(
            ['Overview', 'Players', 'Tickets', 'What to try'],
            array_column($support->get('/admin/api/panel')->json('menu'), 'label'),
        );
        foreach ([
            'r/games',
            'r/games?q=a',
            'r/games/1',
            'r/saves',
            'r/saves/1',
            'r/news',
            'r/news/1',
            'r/news/new',
            'part?resource=games&key=1&id=2',
            // The related list and the table on a player's page.
            'part?resource=players&key=1&id=3.0',
            'part?resource=players&key=1&id=3.1',
            'part?resource=games&key=1&id=3',
            'counts/games',
            'part?page=overview&id=1',
            'part?page=overview&id=2',
        ] as $address) {
            self::assertSame(404, $support->get("/admin/api/{$address}")->status, $address);
        }
        foreach (['sort=games_count', 'sort=-storage', 'filter[storage]=none'] as $query) {
            self::assertSame(422, $support->get("/admin/api/r/players?{$query}")->status, $query);
        }
        $support->get('/admin/api/part?resource=players&key=1&id=4')->assertStatus(200);
        $this->db->execute('update players set favourite_id = 7 where id = 1');
        $title = (string) $admin->get('/admin/api/r/games/7')->json('title');
        $page = $admin->get('/admin/api/r/players/1')->assertStatus(200)->body();
        self::assertStringContainsString($title, $page);
        foreach (['r/players', 'r/players/1', 'p/welcome', 'p/overview', 'counts/players', 'search?q=a'] as $address) {
            $body = $support->get("/admin/api/{$address}")->assertStatus(200)->body();
            self::assertStringNotContainsString($title, $body);
            self::assertDoesNotMatchRegularExpression('/game|storage|favourite/i', str_replace('Plays', '', $body));
        }
    }

    public function testWhatIsHiddenInTheModelIsNowhere(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $token = $this->db->first('select token from players where id = 1')['token'] ?? '';
        $path = $this->db->first('select path from saves where id = 1')['path'] ?? '';
        foreach (['r/players?sort=id', 'r/players/1', 'r/saves?sort=id', 'r/saves/1'] as $address) {
            $body = $admin->get("/admin/api/{$address}")->assertStatus(200)->body();
            self::assertStringNotContainsString((string) $token, $body);
            self::assertStringNotContainsString(str_replace('/', '\\/', (string) $path), $body);
            self::assertStringNotContainsString((string) $path, $body);
            self::assertStringNotContainsString('"path"', $body);
        }
    }

    public function testAResourceOfOneLineHasColumnsFiltersAndAPage(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $list = $admin->get('/admin/api/r/saves');
        self::assertSame(
            ['Id', 'Game', 'Player', 'Note', 'Slot', 'Kind', 'Favourite', 'Created at'],
            array_column($list->json('columns'), 'label'),
        );
        self::assertSame(['kind', 'is_favourite'], array_column($list->json('filters'), 'name'));
        self::assertSame('-id', $list->json('sort'));
        // It has no name of its own, so it is found by those it belongs to.
        self::assertSame('Game or player', $list->json('search'));
        $found = $admin->get('/admin/api/r/saves?q=silva')->json('rows');
        self::assertNotSame([], $found);
        self::assertStringContainsString('Silva', $found[0]['cells'][2]['text']);
        self::assertSame('250', $list->json('rows.0.key'));
        $page = $admin->get('/admin/api/r/saves/250');
        self::assertSame('Save 250', $page->json('title'));
        self::assertSame(['section', 'section', 'aside'], array_column($page->json('blocks'), 'is'));
        // What it belongs to is a step away.
        $game = (string) ($this->db->first('select game_id from saves where id = 250')['game_id'] ?? '');
        self::assertSame("/r/games/{$game}", $page->json('blocks.0.in.0.value.link'));
    }
}

final class Averages extends Resource
{
    public const string AVERAGE = '(select avg(games.size) / 7.3 from games where games.player_id = players.id)';
    public const string LATEST = '(select max(games.played_at) from games where games.player_id = players.id)';

    public string $model = Player::class;

    public function table(Table $table): Table
    {
        return $table->columns(
            Computed::make('average', static fn(array $rows): array => array_map(
                static fn(Player $player): float => $player->id / 3,
                $rows,
            ))->sortBy(self::AVERAGE),
            Computed::make('latest', static fn(array $rows): array => [])->sortBy(self::LATEST),
        );
    }
}

final class Letters extends Resource
{
    public string $model = Ticket::class;

    public function table(Table $table): Table
    {
        return $table->columns(Text::make('body')->sortable()->limit(20))->perPage(7);
    }
}
