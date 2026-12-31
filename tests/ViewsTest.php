<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Section;
use Crab\Deck\Panel;
use Crab\Deck\Report\Stat;
use Crab\Deck\Resource;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\View;
use Crab\Deck\Tests\Support\DemoTestCase;
use Demo\Admin\Games;
use Demo\Admin\Players;
use Demo\Models\Plan;
use Demo\Models\Player;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What stands around a list: its views and their numbers, the file it can be taken away as, and the search over all lists.
 */
final class ViewsTest extends DemoTestCase
{
    #[DataProvider('drivers')]
    public function testEachViewIsTheListItSaysAndIsCounted(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        foreach (['players' => 5, 'tickets' => 4, 'games' => 3] as $list => $many) {
            $views = $admin->get("/admin/api/r/{$list}")->json('views');
            self::assertCount($many, $views);
            $counts = $admin->get("/admin/api/counts/{$list}")->assertStatus(200);
            foreach ($views as ['label' => $label, 'query' => $query]) {
                $total = $admin->get("/admin/api/r/{$list}?{$query}")->assertStatus(200)->json('total');
                self::assertSame($total, $counts->json('views')[$label], "{$list}, {$label}");
            }
            self::assertSame((int) $this->db->table($list)->count(), $counts->json('all'));
        }
        self::assertSame(
            ['', 'filter[plan]=plus,pro', 'filter[plan]=plus,pro&filter[seen]=older,never'],
            array_slice(array_column($admin->get('/admin/api/r/players')->json('views'), 'query'), 0, 3),
        );
        // A default is taken off by a view that says so.
        self::assertSame('filter[status]=', $admin->get('/admin/api/r/tickets')->json('views.3.query'));
    }

    #[DataProvider('drivers')]
    public function testEachOptionOfAFilterSaysHowManyItWouldLeave(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $counts = $admin->get('/admin/api/counts/players?of=plan&filter[plan]=pro&filter[status]=verified')->json(
            'options',
        );
        self::assertSame(['free', 'plus', 'pro'], array_keys($counts));
        foreach ($counts as $plan => $count) {
            $list = $admin->get("/admin/api/r/players?filter[plan]={$plan}&filter[status]=verified");
            self::assertSame($list->json('total'), $count, $plan);
        }
        // Players are too many to be counted one by one, and News does not say how many it has.
        self::assertSame([], $admin->get('/admin/api/counts/games?of=player.name')->json());
        self::assertSame([], $admin->get('/admin/api/counts/news')->json());
    }

    public function testTheSumsAreOfAllThatWasAskedForAndNotOfOnePage(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $list = $admin->get('/admin/api/r/players?filter[plan]=pro');
        $games = $this->db->first(
            "select count(*) as n from games where player_id in (select id from players where plan = 'pro')",
        );
        self::assertSame(['value' => number_format((int) $games['n']), 'label' => 'games'], $list->json('summary.0'));
        self::assertSame([50, 'Player'], [$list->json('per'), $list->json('one')]);
        self::assertArrayNotHasKey('summary', $this->as('support')->get('/admin/api/r/players')->json());
    }

    #[DataProvider('drivers')]
    public function testAFileHasEveryRowOnceWithTheColumnsThatWereAskedFor(string $driver): void
    {
        $this->start($driver, 5);
        $admin = $this->as('admin');
        $answer = $admin->post('/admin/api/export/players', ['sort' => 'name'])->assertStatus(200);
        self::assertSame('text/csv; charset=utf-8', $answer->header('Content-Type'));
        self::assertSame('attachment; filename="players.csv"', $answer->header('Content-Disposition'));
        $lines = self::csv($answer->body());
        self::assertSame(['Player', 'Email', 'Plan', 'Status', 'Last game'], array_slice($lines[0], 0, 5));
        // More than are read at once, and each is there.
        self::assertCount(400, array_slice($lines, 1));
        self::assertCount(400, array_unique(array_column(array_slice($lines, 1), 1)));
        self::assertNotContains('Picture', $lines[0]);

        $some = $admin->post('/admin/api/export/players', [
            'columns' => ['name', 'games_count', 'seen_at'],
            'filter' => ['plan' => 'pro', 'status' => 'verified'],
            'sort' => '-seen_at',
        ]);
        $lines = self::csv($some->body());
        self::assertSame(['Player', 'Email', 'Games', 'Last seen'], $lines[0]);
        self::assertSame(
            $admin->get('/admin/api/r/players?filter[plan]=pro&filter[status]=verified')->json('total'),
            count($lines) - 1,
        );
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', $lines[1][3]);

        $keys = self::csv(
            $admin
                ->post('/admin/api/export/players', [
                    'columns' => ['id'],
                    'keys' => ['7', '3', '99999', 'x'],
                ])
                ->body(),
        );
        self::assertSame([['Number'], ['7'], ['3']], $keys);
    }

    public function testNothingInAFileIsReadAsAFormula(): void
    {
        $this->start();
        foreach (['=1+1', '+49 30', '-2', '@SUM(A1)', 'He said "no", twice'] as $index => $name) {
            Player::findOrFail($index + 1)->save(['name' => $name]);
        }
        $body = $this->as('admin')->post('/admin/api/export/players', [
            'columns' => ['name'],
            'keys' => ['1', '2', '3', '4', '5'],
        ])->body();
        self::assertSame(
            ["'=1+1", "'+49 30", "'-2", "'@SUM(A1)", 'He said "no", twice'],
            array_column(array_slice(self::csv($body), 1), 0),
        );
    }

    public function testOnlyWhoMayTakesRowsAway(): void
    {
        $this->start();
        $support = $this->as('support');
        self::assertArrayNotHasKey('export', $support->get('/admin/api/r/players')->json());
        self::assertTrue($this->as('admin')->get('/admin/api/r/players')->json('export'));
        self::assertSame(404, $support->post('/admin/api/export/players', [])->status);
        self::assertSame(404, $support->post('/admin/api/export/games', [])->status);
        self::assertSame(401, $this->visitor()->post('/admin/api/export/players', [])->status);
        $admin = $this->as('admin');
        // A list that does not say so is not to be had.
        self::assertSame(404, $admin->post('/admin/api/export/news', [])->status);
        foreach ([
            ['columns' => ['token']],
            ['columns' => 'name'],
            ['sort' => 'token'],
            ['filter' => ['token' => 'x']],
            ['q' => ['a']],
            ['after' => 'x'],
        ] as $sent) {
            self::assertSame(
                422,
                $admin->post('/admin/api/export/players', $sent)->status,
                (string) json_encode($sent),
            );
        }
        $other = $admin->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->post('/admin/api/export/players', []);
        self::assertSame(403, $other->status);
    }

    #[DataProvider('drivers')]
    public function testTheSearchOverEverythingFindsWhatEachListWouldForThisPerson(string $driver): void
    {
        $this->start($driver);
        Player::findOrFail(12)->save(['name' => 'Zebulon Quill', 'email' => 'zeb@example.com']);
        $this->db->execute("update games set title = 'Quill of Night' where id = 9");
        $this->db->execute("update tickets set subject = 'Quill is lost', is_open = 0 where id = 5");
        $admin = $this->as('admin');
        $found = $admin->get('/admin/api/search?q=quill')->assertStatus(200);
        self::assertSame(
            ['Players', 'Tickets', 'Games'],
            array_slice(array_column($found->json('groups'), 'label'), 0, 3),
        );
        $player = $found->json('groups.0.rows.0');
        self::assertSame(['12', 'Zebulon Quill', 'zeb@example.com', '/r/players/12'], [
            $player['key'],
            $player['title'],
            $player['text'],
            $player['to'],
        ]);
        // A ticket that is closed is found too, though the list begins with those that are open.
        self::assertContains('5', array_column($found->json('groups.1.rows'), 'key'));
        $many = $admin->get('/admin/api/search?q=example.com')->json('groups.0');
        self::assertSame([5, true], [count($many['rows']), $many['more']]);
        self::assertSame(['groups' => []], $admin->get('/admin/api/search?q=%20')->json());
        self::assertSame(['groups' => []], $admin->get('/admin/api/search')->json());

        $labels = array_column($this->as('support')->get('/admin/api/search?q=quill')->json('groups'), 'label');
        self::assertSame(['Players', 'Tickets'], $labels);
        self::assertSame(401, $this->visitor()->get('/admin/api/search?q=quill')->status);
        foreach (['q[]=a', 'q=%FF', 'q=' . str_repeat('a', 201)] as $query) {
            self::assertSame(422, $admin->get("/admin/api/search?{$query}")->status, $query);
        }
    }

    public function testWhatStandsAroundARowsTitleIsOnItsPageAndItsForm(): void
    {
        $this->start();
        Player::findOrFail(7)->save([
            'banned_at' => null,
            'is_verified' => true,
            'plan' => Plan::Pro,
            'avatar' => null,
        ]);
        $admin = $this->as('admin');
        $head = $admin->get('/admin/api/r/players/7')->json('head');
        self::assertSame(['Player', '7', '/avatars/none.svg'], [$head['one'], $head['key'], $head['picture']]);
        self::assertSame($head['under']['text'], $head['under']['copy']);
        self::assertSame(['Pro', 'Verified'], array_column($head['marks'], 'text'));
        self::assertSame($head, $admin->get('/admin/api/r/players/7/edit')->json('head'));
        // A resource that says nothing of it still says what one of its rows is called.
        $save = $admin->get('/admin/api/r/saves/7');
        self::assertSame(['one' => 'Save', 'key' => '7', 'title' => 'Save 7'], $save->json('head'));
    }

    public function testTheMenuOffersANewRowToWhoMayMakeOne(): void
    {
        $this->start();
        $new = static fn(array $menu): array => array_column($menu, 'new', 'label');
        self::assertSame('New player', $new($this->as('admin')->get('/admin/api/panel')->json('menu'))['Players']);
        self::assertSame([], $new($this->as('support')->get('/admin/api/panel')->json('menu')));
    }

    /**
     * @return iterable<string, array{\Closure(): (Table|Infolist), string}>
     */
    public static function mistakes(): iterable
    {
        $table = static fn(Text ...$columns): Table => Table::make('X')->columns(...$columns);
        $name = Text::make('name')->sortable();
        yield 'a view of a filter that is none' => [
            static fn(): Table => $table($name)->views(View::make('A')->filter('plan', 'pro')),
            'the view "A" is set to a filter "plan", which the table does not have',
        ];
        yield 'a view in an order that is none' => [
            static fn(): Table => $table($name)->views(View::make('A')->sort('email')),
            'the view "A" is sorted by "email", which is no sortable() column',
        ];
        yield 'two views of one name' => [
            static fn(): Table => $table($name)->views(View::make('A'), View::make('A')),
            'two views are called "A"',
        ];
        yield 'a line under it that is computed' => [
            static fn(): Table => $table($name->under(Computed::make('x', static fn(array $rows): array => []))),
            'under() of Text "name" is computed',
        ];
        yield 'a line under it of what there is not' => [
            static fn(): Table => $table($name->under('emial')),
            'Text "emial": Demo\Models\Player has no "emial" to show',
        ];
        yield 'a hidden property beside it' => [
            static fn(): Table => $table($name->tag('token')),
            '#[Hidden], and is never shown',
        ];
        yield 'a picture on a page' => [
            static fn(): Infolist => new Infolist()->schema(Text::make('name')->picture('avatar')),
            'which is for a table',
        ];
        yield 'facts with a list among them' => [
            static fn(): Infolist => new Infolist()->schema(
                Section::make()->facts()->schema(Related::make('games', Games::class)),
            ),
            'is of facts(), which are values alone',
        ];
    }

    /**
     * @param \Closure(): (Table|Infolist) $made
     */
    #[DataProvider('mistakes')]
    public function testAMistakeStopsTheServerFromStarting(\Closure $made, string $says): void
    {
        $this->start(of: 0);
        Mistaken::$made = $made;
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($says);
        Panel::describe('Test', [Mistaken::class, Games::class, Players::class], $this->app->container);
    }

    public function testAnActionStandsOpenOnlyWhereItHasAForm(): void
    {
        $this->start();
        $open = (string) $this->db->first('select min(id) as id from tickets where is_open = 1')['id'];
        $acts = $this->as('admin')->get("/admin/api/r/tickets/{$open}")->json('actions');
        self::assertSame(['reply' => true], array_column($acts, 'open', 'name'));
    }

    public function testAChosenNumberHasItsChartInItsOwnUnit(): void
    {
        $drawn = Stat::make('Revenue', 12.5)
            ->unit('$')
            ->against(10, '1 Dec')
            ->chart(['labels' => ['A', 'B'], 'series' => ['Pro' => [10, 12.5], 'Before' => [8, null]]], lines: [
                'Before',
            ])
            ->draw();
        self::assertSame(['$12.50', '+25% vs 1 Dec', 'green'], [$drawn['value'], $drawn['text'], $drawn['color']]);
        self::assertSame(['bar', '$'], [$drawn['chart']['is'], $drawn['chart']['unit']]);
        self::assertSame(['$10', '$12.50'], $drawn['chart']['series'][0]['shown']);
        self::assertTrue($drawn['chart']['series'][1]['line']);
        $less = static fn(int $now): string => Stat::make('Tickets', $now)
            ->against(10)
            ->lessIsBetter()
            ->draw()['color'];
        self::assertSame(['red', 'green'], [$less(12), $less(8)]);
        self::assertSame('red', Stat::make('Joined', 8)->against(10)->draw()['color']);
    }

    /**
     * @return list<list<string>>
     */
    private static function csv(string $body): array
    {
        self::assertStringStartsWith("\u{FEFF}", $body);
        $file = fopen('php://memory', 'w+');
        fwrite($file, substr($body, 3));
        rewind($file);
        $lines = [];
        while (($line = fgetcsv($file, escape: '')) !== false) {
            $lines[] = $line;
        }
        return $lines;
    }
}

final class Mistaken extends Resource
{
    /**
     * @var \Closure(): (Table|Infolist)
     */
    public static \Closure $made;
    public string $model = Player::class;

    public function table(Table $table): Table
    {
        $made = (self::$made)();
        return $made instanceof Table ? $made : $table;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $made = (self::$made)();
        return $made instanceof Infolist ? $made : $infolist;
    }
}
