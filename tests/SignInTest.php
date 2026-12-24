<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Config\Config;
use Crab\Deck\Access;
use Crab\Deck\Http\ShowPanel;
use Crab\Deck\Http\SignIn;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Session\Sessions;
use Crab\Deck\Session\Tries;
use Crab\Deck\Tests\Support\DemoTestCase;
use Crab\Testing\FrozenClock;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;
use PHPUnit\Framework\Attributes\DataProvider;

final class SignInTest extends DemoTestCase
{
    private const array ADMIN = ['name' => 'admin', 'password' => 'password'];

    protected function setUp(): void
    {
        $this->start(of: 0);
    }

    public function testSigningInGivesThePanelAndACookieThatNoScriptReads(): void
    {
        $answer = $this->visitor()->post('/admin/api/session', self::ADMIN)->assertStatus(200);
        self::assertSame('Ada Admin', $answer->json('person.name'));
        self::assertMatchesRegularExpression(
            '#^deck_session=[0-9a-f]{64}; Path=/admin; HttpOnly; SameSite=Strict$#',
            $answer->header('Set-Cookie'),
        );
        $answer->assertHeader('Cache-Control', 'no-store');
        $token = substr($answer->header('Set-Cookie'), 13, 64);
        $row = $this->db->first('select * from deck_sessions');
        self::assertSame('admin', $row['person'] ?? null);
        self::assertSame(hash('sha256', $token), $row['token'] ?? null);
        self::assertStringNotContainsString(
            $token,
            (string) json_encode($this->db->select('select * from deck_sessions')),
        );
    }

    public function testOverHttpsTheCookieIsOfThisHostAlone(): void
    {
        $answer = $this->visitor()->post('https://demo.example/admin/api/session', self::ADMIN)->assertStatus(200);
        self::assertMatchesRegularExpression(
            '#^__Host-deck=[0-9a-f]{64}; Path=/; Secure; HttpOnly; SameSite=Strict$#',
            $answer->header('Set-Cookie'),
        );
        $token = substr($answer->header('Set-Cookie'), 12, 64);
        $ask = fn(string $cookie): int => $this
            ->visitor()
            ->withHeaders(['Cookie' => $cookie])
            ->get('https://demo.example/admin/api/panel')
            ->status;
        self::assertSame(200, $ask("__Host-deck={$token}"));
        // One of the plain name could have been set by another host of the domain.
        self::assertSame(401, $ask("deck_session={$token}"));
    }

    public function testACookieIsKeptWhenTheBrowserClosesOnlyIfThePanelSaysSo(): void
    {
        $cookie = function (array $settings): string {
            $config = new \Crab\Config\Config([
                'app' => ['url' => 'https://demo.example'],
                'deck' => ['path' => '/admin', 'session' => 3600, ...$settings],
            ]);
            $sessions = new Sessions($this->db, new FrozenClock(self::NOW), $config);
            return (string) $sessions->begin(new \Crab\Http\Request('POST', '/admin/api/session'), 'admin');
        };
        self::assertStringNotContainsString('Max-Age', $cookie([]));
        self::assertStringContainsString('Max-Age=34560000', $cookie(['stays' => true]));
        // The server ends it all the same.
        self::assertSame(
            [new FrozenClock(self::NOW)->now()->getTimestamp() + 3600],
            array_unique(array_map(
                intval(...),
                array_column($this->db->select('select ends_at from deck_sessions'), 'ends_at'),
            )),
        );
    }

    public function testAProxyInFrontIsKnownByTheApplicationsAddress(): void
    {
        $config = new \Crab\Config\Config([
            'app' => ['url' => 'https://demo.example'],
            'deck' => ['path' => '/admin', 'session' => 3600],
        ]);
        $sessions = new Sessions($this->db, new FrozenClock(self::NOW), $config);
        self::assertInstanceOf(Config::class, $config);
        $cookie = (string) $sessions->begin(
            new \Crab\Http\Request('POST', 'http://10.0.0.1/admin/api/session'),
            'admin',
        );
        self::assertStringStartsWith('__Host-deck=', $cookie);
        self::assertStringContainsString('; Secure', $cookie);
    }

    public function testAWrongNameAndAWrongPasswordAreAnsweredAlikeAndAsLate(): void
    {
        $times = [];
        $bodies = [];
        foreach ([
            ['admin',  'wrong'],
            ['nobody', 'password'],
            ['',       'password'],
            ['admin',  ''],
            ['admin',  str_repeat('a', 5_000)],
        ] as [
            $name,
            $password,
        ]) {
            $start = hrtime(true);
            $answer = $this->visitor()->post('/admin/api/session', ['name' => $name, 'password' => $password]);
            $times[] = (hrtime(true) - $start) / 1e9;
            $bodies[] = $answer->assertStatus(422)->body();
            self::assertSame('', $answer->header('Set-Cookie'));
        }
        self::assertCount(1, array_unique($bodies));
        self::assertGreaterThan(0.59, min($times));
        self::assertLessThan(0.1, max($times) - min($times));
        self::assertSame([], $this->db->select('select * from deck_sessions'));
    }

    public function testTheOriginRuleHoldsForSigningInAndOut(): void
    {
        $elsewhere = new \Crab\Testing\Api($this->app);
        $elsewhere->post('/admin/api/session', self::ADMIN)->assertStatus(403);
        $elsewhere
            ->withHeaders(['Origin' => 'https://evil.example', 'Sec-Fetch-Site' => 'cross-site'])
            ->post('/admin/api/session', self::ADMIN)
            ->assertStatus(403);
        $elsewhere->delete('/admin/api/session')->assertStatus(403);
    }

    public function testSigningOutEndsTheSessionOnTheServerToo(): void
    {
        $admin = $this->as('admin');
        $admin->get('/admin/api/panel')->assertStatus(200);
        $out = $admin->delete('/admin/api/session')->assertStatus(204);
        self::assertStringContainsString('deck_session=; Max-Age=0;', $out->header('Set-Cookie'));
        $admin->get('/admin/api/panel')->assertStatus(401);
        // Again, or without ever having signed in, is no mistake.
        $admin->delete('/admin/api/session')->assertStatus(204);
        $this->visitor()->delete('/admin/api/session')->assertStatus(204);
    }

    public function testEachSignInHasATokenOfItsOwnAndEndsTheOneBeforeInThatBrowser(): void
    {
        $first = $this->as('admin');
        $elsewhere = $this->as('admin');
        $again = $first->post('/admin/api/session', ['name' => 'support', 'password' => 'password'])->assertStatus(200);
        self::assertSame('Sam Support', $again->json('person.name'));
        $first->get('/admin/api/panel')->assertStatus(401);
        $elsewhere->get('/admin/api/panel')->assertStatus(200);
        // A token someone chose is never taken up.
        $chosen = str_repeat('a', 64);
        $answer = $this
            ->visitor()
            ->withHeaders(['Cookie' => "deck_session={$chosen}"])
            ->post('/admin/api/session', self::ADMIN);
        self::assertStringNotContainsString($chosen, $answer->header('Set-Cookie'));
    }

    public function testASessionLastsWhileItIsUsedAndEndsWhenItIsNot(): void
    {
        $admin = $this->as('admin');
        $at = function (string $time) use ($admin): int {
            // The clock is shared, as in a worker.
            $clock = $this->app->container->get(Clock::class);
            self::assertInstanceOf(FrozenClock::class, $clock);
            $clock->set($time);
            return $admin->get('/admin/api/panel')->status;
        };
        self::assertSame(200, $at('2026-12-22 23:00:00'));
        self::assertSame(200, $at('2026-12-23 10:00:00'));
        self::assertSame(401, $at('2026-12-23 22:00:01'));
        // What has ended is cleared when someone signs in.
        $this->visitor()->post('/admin/api/session', self::ADMIN)->assertStatus(200);
        self::assertCount(1, $this->db->select('select * from deck_sessions'));
    }

    public function testWhatAPageAsksAgainByItselfKeepsNobodySignedIn(): void
    {
        $admin = $this->as('admin');
        $clock = $this->app->container->get(Clock::class);
        self::assertInstanceOf(FrozenClock::class, $clock);
        foreach ([
            '2026-12-22 20:00:00' => 200,
            '2026-12-22 23:59:59' => 200,
            '2026-12-23 00:00:01' => 401,
        ] as $time => $status) {
            $clock->set($time);
            self::assertSame($status, $admin->get('/admin/api/panel', headers: ['Deck-Again' => '1'])->status, $time);
        }
    }

    public function testOneWhoMayNoLongerUseThePanelIsOutAtOnceAndForGood(): void
    {
        $access = new class implements Access {
            public bool $knows = true;

            public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
            {
                return $this->person($name);
            }

            public function person(string $id): ?Person
            {
                return $this->knows ? new Person($id, $id) : null;
            }

            public function rows(Person $person, Resource $resource, ModelQuery $rows): void {}

            public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
            {
                return true;
            }
        };
        $this->app->container->instance(Access::class, $access);
        $admin = $this->as('admin');
        $admin->get('/admin/api/panel')->assertStatus(200);
        $access->knows = false;
        $admin->get('/admin/api/panel')->assertStatus(401);
        $access->knows = true;
        $admin->get('/admin/api/panel')->assertStatus(401);
    }

    public function testAStampThatChangesEndsEverySessionOfThatPerson(): void
    {
        $access = new class implements Access {
            public ?string $stamp = 'first';

            public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
            {
                return $this->person($name);
            }

            public function person(string $id): ?Person
            {
                return new Person($id, $id, $id === 'admin' ? $this->stamp : null);
            }

            public function rows(Person $person, Resource $resource, ModelQuery $rows): void {}

            public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
            {
                return true;
            }
        };
        $this->app->container->instance(Access::class, $access);
        [$here, $there, $other] = [$this->as('admin'), $this->as('admin'), $this->as('support')];
        $here->get('/admin/api/panel')->assertStatus(200);
        self::assertStringNotContainsString(
            'first',
            (string) json_encode($this->db->select('select * from deck_sessions')),
        );

        $access->stamp = 'second';
        $here->get('/admin/api/panel')->assertStatus(401);
        $there->get('/admin/api/panel')->assertStatus(401);
        $other->get('/admin/api/panel')->assertStatus(200);
        $access->stamp = 'first';
        $here->get('/admin/api/panel')->assertStatus(401);
        $this->as('admin')->get('/admin/api/panel')->assertStatus(200);

        // Nor does one from before stamps go on.
        $this->db->execute('update deck_sessions set stamp = null');
        $this->as('admin')->get('/admin/api/panel')->assertStatus(200);
        self::assertCount(
            1,
            $this->db->select("select * from deck_sessions where person = 'admin' and stamp is not null"),
        );
    }

    public function testTooManyTriesForOneNameWaitWhateverTheAddressAndTheNamesSpelling(): void
    {
        $this->quick();
        for ($try = 0; $try < 10; $try++) {
            $this->try(($try % 2) === 0 ? 'Admin ' : 'admin', "192.0.2.{$try}")->assertStatus(422);
        }
        $answer = $this->try('admin', '192.0.2.99', 'password')->assertStatus(429);
        self::assertSame('Too many tries. Wait 10 minutes and try again.', $answer->json('error.message'));
        $answer->assertHeader('Retry-After', '600');
        // Another is not kept out, and the time passes.
        $this->try('support', '192.0.2.99', 'password')->assertStatus(200);
        $clock = $this->app->container->get(Clock::class);
        self::assertInstanceOf(FrozenClock::class, $clock);
        $clock->set('2026-12-22 12:10:00');
        $this->try('admin', '192.0.2.99', 'password')->assertStatus(200);
    }

    public function testTooManyTriesFromOneAddressWaitWhateverTheNames(): void
    {
        $this->quick();
        for ($try = 0; $try < 30; $try++) {
            $this->try("name{$try}", '2001:db8:1:2::' . dechex($try))->assertStatus(422);
        }
        $this->try('admin', '2001:db8:1:2:ffff::1', 'password')->assertStatus(429);
        $this->try('admin', '2001:db8:1:3::1', 'password')->assertStatus(200);
    }

    public function testGettingInStartsTheNamesCountAgain(): void
    {
        $this->quick();
        for ($round = 0; $round < 3; $round++) {
            for ($try = 0; $try < 9; $try++) {
                $this->try('admin', "192.0.{$round}.{$try}")->assertStatus(422);
            }
            $this->try('admin', "192.0.{$round}.99", 'password')->assertStatus(200);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformed(): iterable
    {
        yield 'no password' => [['name' => 'admin']];
        yield 'a list' => [['name' => ['admin'], 'password' => 'password']];
        yield 'more than is asked' => [[...self::ADMIN, 'person' => 'admin']];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('malformed')]
    public function testWhatIsNoSignInIsRefused(array $body): void
    {
        $answer = $this->visitor()->post('/admin/api/session', $body)->assertStatus(422);
        self::assertStringNotContainsString('password"', str_replace('"password":[', '', $answer->body()));
    }

    public function testAMissingTableSaysWhatToRun(): void
    {
        $this->db->execute('drop table deck_sessions');
        $error = null;
        try {
            $this->app->container->get(Sessions::class)->begin(new \Crab\Http\Request('POST', '/'), 'admin');
        } catch (\LogicException $error) {
        }
        self::assertStringContainsString('php cua deck:install', (string) $error?->getMessage());
    }

    /**
     * A sign-in that takes no time and holds nothing back, for tests of many tries.
     */
    private function quick(): void
    {
        $access = $this->app->container->get(Access::class);
        $this->app->container->instance(Access::class, new class($access) implements Access {
            public function __construct(
                private readonly Access $access,
            ) {}

            public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
            {
                return hash_equals('password', $password) ? $this->person($name) : null;
            }

            public function person(string $id): ?Person
            {
                return $this->access->person($id);
            }

            public function rows(Person $person, Resource $resource, ModelQuery $rows): void {}

            public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
            {
                return $this->access->may($person, $do, $on, $row);
            }
        });
        $container = $this->app->container;
        $container->instance(
            SignIn::class,
            new SignIn(
                $container->get(Access::class),
                $container->get(Sessions::class),
                $container->get(Tries::class),
                $container->get(ShowPanel::class),
                0.0,
            ),
        );
    }

    private function try(
        string $name,
        string $address,
        #[\SensitiveParameter]
        string $password = 'wrong',
    ): \Crab\Testing\ApiResponse {
        $response = $this->app->handle(new \Crab\Http\Request(
            'POST',
            'http://localhost/admin/api/session',
            ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Sec-Fetch-Site' => 'same-origin'],
            json_encode(['name' => $name, 'password' => $password], JSON_THROW_ON_ERROR),
            serverParams: ['REMOTE_ADDR' => $address],
        ));
        return new \Crab\Testing\ApiResponse($response);
    }
}
