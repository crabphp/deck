<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Tests\Support\About;
use Crab\Deck\Tests\Support\Authors;
use Crab\Deck\Tests\Support\Books;
use Crab\Deck\Tests\Support\Everyone;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Http\Request;
use Crab\Testing\Api;
use Crab\Testing\WorkerHarness;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/Support/Panels.php';

final class HttpTest extends PanelTestCase
{
    private const array CHANGE = [
        'resource' => 'books',
        'turn' => 4,
        'values' => ['title' => 'A', 'note' => ''],
        'changed' => ['title'],
        'byHand' => ['title'],
    ];

    public function testTheMenuHasWhatThisPersonMaySee(): void
    {
        $api = $this->api($this->app([About::class, Books::class, Authors::class], new Everyone(['ada see'])));
        self::assertSame([], $api->get('/admin/api/panel')->json('menu'));
        $panel = $api->withHeaders(['X-Person' => 'grace'])->get('/admin/api/panel')->assertStatus(200);
        self::assertSame('Test', $panel->json('name'));
        self::assertSame('Grace', $panel->json('person.name'));
        self::assertSame(
            [
                ['label' => 'About', 'to' => '/p/about'],
                ['label' => 'Books', 'to' => '/r/books', 'new' => 'New book'],
                ['label' => 'Authors', 'to' => '/r/authors'],
            ],
            $panel->json('menu'),
        );
        $panel->assertHeader('Cache-Control', 'no-store');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reads(): iterable
    {
        yield 'the menu' => ['/admin/api/panel'];
        yield 'a page' => ['/admin/api/p/about'];
        yield 'a row' => ['/admin/api/r/books/1'];
        yield 'a form' => ['/admin/api/r/books/new'];
    }

    #[DataProvider('reads')]
    public function testNobodyIsToldAnything(string $address): void
    {
        $app = $this->app([About::class, Books::class]);
        new Api($app)
            ->get($address)
            ->assertStatus(401)
            ->assertHeader('Cache-Control', 'no-store');
    }

    public function testAChangeIsTakenFromSomeoneKnownOnThisSiteAlone(): void
    {
        $app = $this->app([Books::class]);
        new Api($app, ['Sec-Fetch-Site' => 'same-origin'])
            ->post('/admin/api/live', self::CHANGE)
            ->assertStatus(401);
        $elsewhere = new Api($app, ['X-Person' => 'ada']);
        $elsewhere->post('/admin/api/live', self::CHANGE)->assertStatus(403);
        $elsewhere
            ->withHeaders(['Origin' => 'https://evil.example'])
            ->post('/admin/api/live', self::CHANGE)
            ->assertStatus(403);
    }

    public function testWhatIsNotThereAndWhatMayNotBeSeenAreAnsweredAlike(): void
    {
        $app = $this->app(
            [About::class, Books::class, Authors::class],
            new Everyone(['ada see 2', 'grace see', 'grace create']),
        );
        $ada = $this->api($app);
        foreach ([
            '/admin/api/p/nothing',
            '/admin/api/p/books',
            '/admin/api/r/nothing/1',
            '/admin/api/r/about/1',
            // No such row, a key that is none, and a row this person may not see.
            '/admin/api/r/books/3',
            '/admin/api/r/books/1x',
            '/admin/api/r/books/2',
            // It can only be looked at.
            '/admin/api/r/authors/new',
            '/admin/api/nothing',
        ] as $address) {
            self::assertSame(404, $ada->get($address)->status, $address);
        }
        $grace = $this->api($app, 'grace');
        self::assertSame(404, $grace->get('/admin/api/p/about')->status);
        self::assertSame(404, $grace->get('/admin/api/r/books/new')->status);
        self::assertSame(404, $grace->post('/admin/api/live', self::CHANGE)->status);
    }

    public function testAnUnknownNameIsRefusedByTheServer(): void
    {
        $api = $this->api($this->app([Books::class]));
        foreach ([
            [...self::CHANGE, 'values' => ['title' => 'A', 'note' => '', 'token' => 'x']],
            [...self::CHANGE, 'changed' => ['token']],
            [...self::CHANGE, 'changed' => ['note']],
            [...self::CHANGE, 'id' => '0.1'],
            [...self::CHANGE, 'values' => 'all'],
        ] as $change) {
            $api->post('/admin/api/live', $change)->assertStatus(422);
        }
        $api->post('/admin/api/live', [...self::CHANGE, 'resource' => 'users'])->assertStatus(404);
    }

    public function testThePageLetsNoScriptRunButItsOwn(): void
    {
        $app = $this->app([], config: [
            'deck' => [
                'path' => '/staff',
                'name' => 'A "B" <c>',
                'images' => ['https://cdn.example.com'],
            ],
        ]);
        $page = $app->handle(new Request('GET', '/staff/r/books/new', ['Cookie' => 'deck_theme=light']));
        $html = (string) $page->getBody();
        $policy = $page->getHeaderLine('Content-Security-Policy');
        self::assertSame(200, $page->getStatusCode());
        self::assertSame(1, preg_match("/script-src 'nonce-([^']+)';/", $policy, $match));
        self::assertStringContainsString("default-src 'none'", $policy);
        self::assertStringContainsString("img-src 'self' data: https://cdn.example.com;", $policy);
        self::assertStringContainsString("frame-ancestors 'none'", $policy);
        self::assertSame(1, substr_count($html, '<script'));
        self::assertStringContainsString('nonce="' . $match[1] . '"', $html);
        self::assertStringContainsString('<base href="/staff/"', $html);
        self::assertStringContainsString('A &quot;B&quot; &lt;c&gt;', $html);
        self::assertStringContainsString('data-theme="light"', $html);
        self::assertStringNotContainsString('%DECK_', $html);
        // People type a slash at the end, and no address of the panel's is without its page.
        foreach (['/staff', '/staff/', '/staff/sign-in?to=/r/books'] as $address) {
            self::assertSame(200, $app->handle(new Request('GET', $address))->getStatusCode(), $address);
        }
        $again = $app->handle(new Request('GET', '/staff', ['Cookie' => 'deck_theme=%22%3E%3Cscript%3E']));
        self::assertStringNotContainsString($match[1], $again->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('data-theme="auto"', (string) $again->getBody());
    }

    public function testTheBuiltFilesAreKeptForGoodAndNothingElseIsRead(): void
    {
        $app = $this->app([]);
        $html = (string) $app->handle(new Request('GET', '/admin'))->getBody();
        self::assertSame(1, preg_match('#src="\./(assets/[^"]+\.js)"#', $html, $match));
        $script = $app->handle(new Request('GET', '/admin/' . $match[1]));
        self::assertSame(200, $script->getStatusCode());
        self::assertSame('public, max-age=31536000, immutable', $script->getHeaderLine('Cache-Control'));
        self::assertStringStartsWith('text/javascript', $script->getHeaderLine('Content-Type'));
        foreach (['..%2findex.html', '..%2f..%2f..%2fcomposer.json', 'nothing.js', '..'] as $file) {
            self::assertSame(404, $app->handle(new Request('GET', "/admin/assets/{$file}"))->getStatusCode(), $file);
        }
    }

    public function testThePanelCanBeAtTheRoot(): void
    {
        $app = $this->app([About::class], config: ['deck' => ['path' => '/']]);
        self::assertSame('About', $this->api($app)->get('/api/p/about')->json('title'));
        self::assertStringContainsString(
            '<base href="/"',
            (string) $app->handle(new Request('GET', '/p/about'))->getBody(),
        );
    }

    /**
     * One worker, the same objects, and each request waits in the middle of
     * the other: what one is answered must be of its own person, row and values.
     */
    public function testTwoPeopleAtOnceNeverSeeEachOthersRowPersonOrValues(): void
    {
        // A worker has a loop of its own, and with it a connection of its own, so the rows are in a file.
        $file = (string) tempnam(sys_get_temp_dir(), 'deck');
        $app = $this->app([Books::class], config: [
            'database' => ['connections' => ['main' => ['dsn' => "sqlite:{$file}"]]],
        ]);
        $ask = function (string $person, int $book) use ($app): array {
            $api = $this->api($app, $person);
            return [
                $api->get("/admin/api/r/books/{$book}")->assertStatus(200)->json('blocks'),
                $api
                    ->post('/admin/api/live', [
                        ...self::CHANGE,
                        'values' => ['title' => "by {$person}", 'note' => ''],
                    ])
                    ->assertStatus(200)
                    ->json(),
            ];
        };
        $answers = WorkerHarness::run([], static function ($worker) use ($ask): array {
            $grace = $worker->spawn(static fn(): array => $ask('grace', 2));
            $ada = $ask('ada', 1);
            return [$ada, $grace->await()];
        });
        unlink($file);
        $log = $app->container->get(Support\Pause::class)->log;
        // They did overlap: the second began while the first waited, and ended before it.
        self::assertSame(['ada waits', 'grace waits', 'grace goes on'], array_slice($log, 0, 3));
        [
            [$adaRow,   $adaForm],
            [$graceRow, $graceForm],
        ] = $answers;
        self::assertSame('Ada 1, then Ada 1', $adaRow[0]['value']['text']);
        self::assertSame('1', $adaRow[1]['value']['text']);
        self::assertSame('Ada reads 1', $adaRow[2]['text']);
        self::assertSame('Grace 2, then Grace 2', $graceRow[0]['value']['text']);
        self::assertSame('Grace reads 2', $graceRow[1]['text']);
        self::assertCount(2, $graceRow);
        self::assertSame(['note' => 'Ada: by ada, by ada'], $adaForm['set']);
        self::assertSame(['note'], $adaForm['state']['required']);
        self::assertSame(['note' => 'Grace: by grace, by grace'], $graceForm['set']);
        self::assertSame([], $graceForm['state']['required']);
    }
}
