<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Cache\ArrayStore;
use Crab\Contracts\Cache\Store;
use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Database\Migrator;
use Crab\Deck\Protocol\Protocol;
use Crab\Deck\Tests\Support\Shapes;
use Crab\Http\Request;
use Crab\Testing\FrozenClock;
use PHPUnit\Framework\TestCase;

/**
 * Writes what PHP really sends to tests/protocol, where the interface's own
 * tests draw it. CI fails when a file there is not the one committed.
 */
final class ProtocolTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/protocol';

    public function testTheInterfacesTypesAreWhatThePhpSays(): void
    {
        self::assertStringEqualsFile(
            dirname(__DIR__) . '/ui/src/protocol.ts',
            Protocol::typescript(),
            'Run composer protocol, and commit ui/src/protocol.ts.',
        );
    }

    public function testTheExamplesArePhpsOwnAnswersAndFitTheProtocol(): void
    {
        $app = $this->demo();
        $cookie = '';
        $ask = static function (string $method, string $path, ?array $json = null) use ($app, &$cookie): object {
            $response = $app->handle(new Request(
                $method,
                'http://127.0.0.1' . $path,
                [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Sec-Fetch-Site' => 'same-origin',
                    'Cookie' => $cookie,
                ],
                $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR),
                serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
            ));
            $cookie = explode(';', $response->getHeaderLine('Set-Cookie') ?: $cookie)[0];
            return json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
        };
        $act = static fn(string $resource, string $action, string $at, array $keys, array $values = []): object => $ask(
            'POST',
            '/admin/api/act',
            [
                'resource' => $resource,
                'action' => $action,
                'at' => $at,
                'keys' => $keys,
                'values' => (object) $values,
                'once' => bin2hex(random_bytes(8)),
            ],
        );
        $signIn = ['name' => 'admin', 'password' => 'password'];
        $change = [
            'resource' => 'news',
            'turn' => 1,
            'values' => [
                'title' => 'Hello, World',
                'slug' => '',
                'summary' => '',
                'body' => '',
                'cover' => [],
                'kind' => 'event',
                'section' => 'client',
                'is_published' => true,
                'published_at' => '2026-12-22T12:00',
            ],
            'changed' => ['title', 'kind'],
            'byHand' => ['title'],
        ];
        $examples = [
            'sign-in' => ['SignIn', (object) $signIn],
            'panel' => ['Panel', $ask('POST', '/admin/api/session', $signIn)],
            'page' => ['Screen', $ask('GET', '/admin/api/p/welcome')],
            'row' => ['Screen', $ask('GET', '/admin/api/r/players/1')],
            'list' => ['List', $ask('GET', '/admin/api/r/players?filter[plan]=pro')],
            'list-empty' => ['List', $ask('GET', '/admin/api/r/tickets')],
            'counts' => ['Counts', $ask('GET', '/admin/api/counts/players')],
            'counts-options' => ['Counts', $ask('GET', '/admin/api/counts/players?of=plan&filter[status]=verified')],
            'found' => ['Found', $ask('GET', '/admin/api/search?q=ada')],
            'part-share' => ['Chart', $ask('GET', '/admin/api/part?resource=players&key=1&id=3.0')],
            'part-related' => ['List', $ask('GET', '/admin/api/part?resource=players&key=1&id=3.1&sort=title')],
            'part-table' => ['List', $ask('GET', '/admin/api/part?page=welcome&id=5')],
            'row-ticket' => ['Screen', $ask('GET', '/admin/api/r/tickets/1')],
            'part-talk' => ['Talk', $ask('GET', '/admin/api/part?resource=tickets&key=1&id=1')],
            'overview' => ['Screen', $ask('GET', '/admin/api/p/overview')],
            'overview-stats' => ['Stats', $ask('GET', '/admin/api/part?page=overview&id=0&on[period]=7')],
            'overview-rank' => ['Chart', $ask('GET', '/admin/api/part?page=overview&id=1&on[period]=7')],
            'overview-heat' => ['Chart', $ask('GET', '/admin/api/part?page=overview&id=2&on[period]=7')],
            'form' => ['Screen', $ask('GET', '/admin/api/r/news/new')],
            'change' => ['Change', json_decode((string) json_encode($change))],
            'changed' => ['Changed', $ask('POST', '/admin/api/live', $change)],
            'list-acting' => ['List', $ask('GET', '/admin/api/r/games')],
            'dialog' => ['ActForm', $ask('GET', '/admin/api/act?resource=players&action=ban&at=page&key=30')],
            'dialog-asking' => ['ActForm', $ask('GET', '/admin/api/act?resource=players&action=unban&at=row&key=1')],
            'did' => ['Done', $act('players', 'ban', 'page', ['30'], ['reason' => 'Sold copies.'])],
            'did-some' => ['Done', $act('players', 'ban', 'bulk', ['31', '1', '999'], ['reason' => 'Sold copies.'])],
            'did-not' => ['Failure', $act('players', 'ban', 'page', ['1'], ['reason' => ''])],
            'form-filled' => ['Screen', $ask('GET', '/admin/api/r/catalogue/1/edit')],
            'form-refused' => [
                'Failure',
                $ask('PATCH', '/admin/api/r/catalogue/1', [
                    'values' => [
                        'name' => '',
                        'slug' => 'A slug',
                        'system' => 'gba',
                        'about' => '',
                        'releases' => [['values' => ['version' => '1.0', 'sha1' => 'none', 'released_on' => '']]],
                        'boxart' => [],
                        'tags' => [],
                        'player_id' => '',
                    ],
                    'changed' => ['name', 'slug', 'releases'],
                    'once' => bin2hex(random_bytes(8)),
                ]),
            ],
            'options-found' => ['Options', $ask('GET', '/admin/api/options?resource=games&field=player_id&q=ada')],
            'preview-made' => ['Preview', $ask('POST', '/admin/api/preview', ['text' => "# A\n\n- **b** <i>\n"])],
            'report' => ['Screen', $ask('GET', '/admin/api/p/growth')],
            'report-stats' => ['Stats', $ask('GET', '/admin/api/part?page=growth&id=0&on[window]=90')],
            'report-chart' => ['Chart', $ask('GET', '/admin/api/part?page=growth&id=2')],
            'report-list' => ['List', $ask('GET', '/admin/api/part?page=growth&id=12')],
            'failure' => ['Failure', $ask('GET', '/admin/api/r/players/999')],
        ];
        // Written by hand, for states that would take much to come by: the interface's tests rest on what is in them.
        foreach ([
            'screen-actions' => 'Screen',
            'list-actions' => 'List',
            'act-form' => 'ActForm',
            'act' => 'ActNow',
            'done' => 'Done',
            'done-some' => 'Done',
            'done-run' => 'Done',
            'run' => 'Run',
            'save' => 'Save',
            'form-inputs' => 'Screen',
            'form-errors' => 'Failure',
            'file' => 'File',
            'options' => 'Options',
            'preview' => 'Preview',
            'later' => 'Screen',
            'page-parts' => 'Screen',
            'screen-written' => 'Screen',
            'stats' => 'Stats',
            'chart-line' => 'Chart',
            'chart-bars' => 'Chart',
            'chart-empty' => 'Chart',
            'list-searching' => 'List',
        ] as $name => $type) {
            $examples[$name] = [$type, json_decode((string) file_get_contents(self::FOLDER . "/{$name}.json"))];
        }
        $drawn = [];
        foreach ($examples as $name => [$type, $json]) {
            self::assertNull(Shapes::problem($type, $json), "{$name}: " . Shapes::problem($type, $json));
            $text =
                json_encode(
                    $json,
                    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                ) . "\n";
            file_put_contents(self::FOLDER . "/{$name}.json", $text);
            preg_match_all('/"is": "([^"]+)"/', $text, $match);
            $drawn = [...$drawn, ...$match[1]];
        }
        self::assertSame([], array_diff(array_keys(Protocol::blocks()), $drawn), 'Every block is in an example.');
    }

    public function testADifferenceIsFound(): void
    {
        $value = static fn(array $value): ?string => Shapes::problem('Value', (object) $value);
        self::assertNull($value(['text' => 'a', 'badge' => 'red']));
        self::assertSame('$.text is missing', $value([]));
        self::assertSame('$.badge is not "gray" | "amber" | "green" | "orange" | "red" | "blue"', $value([
            'text' => 'a',
            'badge' => 'pink',
        ]));
        self::assertSame('$.style is not in the protocol', $value(['text' => 'a', 'style' => 'b']));
    }

    /**
     * The demo on an empty database in memory, with one player whose every value is known.
     */
    private function demo(): App
    {
        putenv('DB_DSN=sqlite::memory:');
        putenv('DEMO_ZONE=UTC');
        try {
            $app = require dirname(__DIR__) . '/demo/app.php';
        } finally {
            putenv('DB_DSN');
            putenv('DEMO_ZONE');
        }
        self::assertInstanceOf(App::class, $app);
        $app->container->instance(Clock::class, new FrozenClock('2026-12-22 12:00:00'));
        $app->container->instance(Store::class, new ArrayStore());
        $app->container->get(Migrator::class)->run();
        $db = $app->container->get(Database::class);
        $db->table('games')->insert([
            'id' => 7,
            'created_at' => '2026-02-01 10:00:00',
            'player_id' => 1,
            'title' => 'Lunar Harbor',
            'system' => 'gba',
            'sha1' => sha1('7'),
            'size' => 8_388_608,
            'played_at' => '2026-12-20 12:00:00',
        ]);
        $player = [
            'created_at' => '2025-03-01 08:30:00',
            'plan' => 'pro',
            'settings' => '{"volume":70,"pads":[{"port":1}]}',
            'token' => 'never-sent',
        ];
        $db->table('players')->insert([
            ...$player,
            'id' => 1,
            'name' => 'Ada Nguyễn',
            'email' => 'ada@example.com',
            'avatar' => '/avatars/1.svg',
            'is_verified' => true,
            'bio' => str_repeat('Collects cartridges & boxes. ', 8),
            'favourite_id' => 7,
            'seen_at' => '2026-12-22 09:00:00',
            'banned_at' => '2026-12-01 10:00:00',
            'ban_reason' => 'Sold copies.',
        ]);
        $db->table('players')->insertMany(array_map(
            static fn(int $id): array => [
                ...$player,
                'id' => $id,
                'name' => "山田 太郎 {$id} 🎮",
                'email' => "taro-{$id}@example.com",
                'avatar' => null,
                'is_verified' => false,
                'favourite_id' => null,
                'seen_at' => null,
            ],
            range(2, 27),
        ));
        $db->table('players')->insertMany(array_map(
            static fn(int $id): array => [
                'created_at' => '2025-03-01 08:30:00',
                'plan' => 'free',
                'settings' => '[]',
                'token' => 'never-sent',
                'id' => $id,
                'name' => "Player {$id}",
                'email' => "player-{$id}@example.com",
                'is_verified' => false,
            ],
            range(28, 60),
        ));
        $db->table('tickets')->insert([
            'id' => 1,
            'created_at' => '2026-12-20 10:00:00',
            'player_id' => 1,
            'subject' => 'My save is gone',
            'body' => "It was there <b>yesterday</b>.\nWhat can I do?",
            'priority' => 2,
            'is_open' => false,
        ]);
        $db->table('replies')->insert([
            'id' => 1,
            'created_at' => '2026-12-20 12:00:00',
            'ticket_id' => 1,
            'staff' => 'Ada Admin',
            'body' => 'It is back.',
        ]);
        $db->table('plays')->insertMany([
            ['day' => '2026-12-21', 'system' => 'psx', 'number' => 12],
            ['day' => '2026-12-22', 'system' => 'gba', 'number' => 30],
            ['day' => '2026-12-10', 'system' => 'gba', 'number' => 20],
        ]);
        $db->table('play_hours')->insertMany([
            ['weekday' => 0, 'hour' => 4, 'number' => 2],
            ['weekday' => 5, 'hour' => 20, 'number' => 90],
        ]);
        $db->table('tags')->insertMany([['id' => 1, 'name' => 'Calm'], ['id' => 2, 'name' => 'Race']]);
        $db->table('catalogue')->insert([
            'id' => 1,
            'name' => 'Lunar Harbor',
            'slug' => 'lunar-harbor',
            'system' => 'gba',
            'about' => 'A **calm** game.',
            'player_id' => 1,
        ]);
        $db->table('releases')->insert(['id' => 1, 'entry_id' => 1, 'version' => '1.0', 'sha1' => sha1('1')]);
        $db->table('entry_tag')->insert(['entry_id' => 1, 'tag_id' => 1]);
        return $app;
    }
}
