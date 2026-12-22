<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Contracts\Clock\Clock;
use Crab\Deck\Access;
use Crab\Deck\Action\RunLater;
use Crab\Deck\Action\Runs;
use Crab\Deck\File\File;
use Crab\Deck\File\Files;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Tests\Support\DemoTestCase;
use Crab\Http\Factory;
use Crab\Http\UploadedFile;
use Crab\Testing\Api;
use Crab\Testing\ApiResponse;
use Crab\Testing\FrozenClock;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;
use Demo\Admin\Games;
use Demo\Models\Game;
use Demo\Models\Player;
use Demo\Models\Post;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What happens to what one person does when someone else, or a failure, comes in between.
 */
final class MeanwhileTest extends DemoTestCase
{
    #[DataProvider('drivers')]
    public function testTheSecondWhoChangesAFieldIsToldAndDecides(string $driver): void
    {
        $this->start($driver);
        [$one, $other] = [$this->as('admin'), $this->as('admin')];
        $first = $one->get('/admin/api/r/players/3/edit')->json('form.values');
        $second = $other->get('/admin/api/r/players/3/edit')->json('form.values');
        $this->patch($one, 'players/3', $first, [
            'name' => 'By one',
            'is_verified' => !$first['is_verified'],
        ])->assertStatus(200);
        $late = $this->patch($other, 'players/3', $second, [
            'name' => 'By the other',
            'bio' => 'Mine',
        ])->assertStatus(409);
        self::assertSame(['name' => 'By one'], $late->json('error.now.values'));
        self::assertSame(
            ['name' => ['Name was changed by someone else meanwhile, to “By one”.']],
            $late->json('error.fields'),
        );
        self::assertNotSame('Mine', Player::findOrFail(3)->bio, 'All of it or nothing.');
        // Theirs is to stand: it says that it knows what is there.
        $this->patch(
            $other,
            'players/3',
            [...$second, ...$late->json('error.now.values')],
            [
                'name' => 'By the other',
                'bio' => 'Mine',
            ],
        )->assertStatus(200);
        $player = Player::findOrFail(3);
        self::assertSame(['By the other', 'Mine', !$first['is_verified']], [
            $player->name,
            $player->bio,
            $player->is_verified,
        ]);
        // What both wrote alike is no trouble.
        $this->patch($one, 'players/3', $first, ['name' => 'By the other'])->assertStatus(200);
    }

    #[DataProvider('drivers')]
    public function testARowThatIsGoneIsNotSaved(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $id = (int) Post::query()->first()?->id;
        $values = $admin->get("/admin/api/r/news/{$id}/edit")->json('form.values');
        $this->db->table('covers')->delete();
        // It goes between the reading of the row and the saving of it.
        $this->db->table('news')->where('id', $id)->delete();
        $this->patch($admin, "news/{$id}", $values, ['title' => 'Nobody has it'])->assertStatus(404);
    }

    #[DataProvider('drivers')]
    public function testAFieldOfARowInTheFormIsAskedAboutToo(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $id = (int) $this->db->first('select entry_id from releases order by id limit 1')['entry_id'];
        $values = $admin->get("/admin/api/r/catalogue/{$id}/edit")->json('form.values');
        $opened = $values['releases'];
        $key = (int) $opened[0]['key'];
        $this->db->table('releases')->where('id', $key)->update(['version' => 'theirs']);
        $mine = $opened;
        $mine[0]['values']['version'] = 'mine';
        $late = $this->patch($admin, "catalogue/{$id}", $values, ['releases' => $mine])->assertStatus(409);
        self::assertSame(
            ['releases.0.version' => ['Version was changed by someone else meanwhile, to “theirs”.']],
            $late->json('error.fields'),
        );
        $gone = $this->patch($admin, "catalogue/{$id}", $values, [
            'releases' => [
                ...array_slice($opened, 1),
                ['values' => ['version' => '9', 'sha1' => sha1('9'), 'released_on' => '']],
            ],
        ])->assertStatus(409);
        self::assertStringStartsWith(
            'In a row that is taken away here',
            (string) $gone->json('error.fields.releases.0'),
        );
        $this->patch(
            $admin,
            "catalogue/{$id}",
            [...$values, ...$late->json('error.now.values')],
            ['releases' => $mine],
        )->assertStatus(200);
        self::assertSame('mine', $this->db->table('releases')->find($key)['version'] ?? null);
    }

    #[DataProvider('drivers')]
    public function testACopyThatNoRowNamesGoesWhateverHappened(string $driver): void
    {
        $this->start($driver);
        $file = $this->file();
        $file->place('covers/a.png', 'public');
        self::assertSame(['covers/a.png'], $this->kept());
        self::assertSame(
            1,
            $this->db->table('deck_places')->count(),
            'It is noted, and no transaction decides about the note.',
        );
        // The server is killed before the transaction ends: nothing of it is left but the note.
        try {
            $this->db->transaction(static function () use ($file): void {
                $file->keep();
                throw new \RuntimeException('Killed.');
            });
        } catch (\RuntimeException) {
        }
        $files = $this->app->container->get(Files::class);
        $files->clear();
        self::assertSame(['covers/a.png'], $this->kept(), 'A form may still be saving it.');
        $this->later(3_601);
        $files->clear();
        self::assertSame([], $this->kept());
        self::assertSame(0, $this->db->table('deck_places')->count());
    }

    #[DataProvider('drivers')]
    public function testACopyThatARowNamesStaysWhenTheAnswerToCommitIsLost(string $driver): void
    {
        $this->start($driver);
        $file = $this->file();
        $file->place('covers/a.png', 'public');
        $this->db->transaction(static fn() => $file->keep());
        // Whoever committed was told that it failed, and undoes it.
        $file->undo();
        $this->later(3_601);
        $this->app->container->get(Files::class)->clear();
        self::assertSame(['covers/a.png'], $this->kept());
    }

    public function testACopyThatWasTakenAwayIsNotKept(): void
    {
        $this->start();
        $file = $this->file();
        $file->place('covers/a.png', 'public');
        $this->later(3_601);
        $this->app->container->get(Files::class)->clear();
        $this->expectExceptionMessage('It took so long');
        $this->db->transaction(static fn() => $file->keep());
    }

    public function testAFileIsPutBeforeTheTransactionAndKeptInIt(): void
    {
        $this->start();
        $file = $this->file();
        self::assertStringContainsString('Call it before the transaction', self::refusal(fn() => $this->db->transaction(
            static fn() => $file->place('covers/a.png', 'public'),
        )));
        self::assertStringContainsString('with place() first', self::refusal(fn() => $this->db->transaction(
            static fn() => $file->keep(),
        )));
        $file->place('covers/a.png', 'public');
        self::assertStringContainsString('belongs into the transaction', self::refusal($file->keep(...)));
        self::assertStringContainsString('a file at covers/a.png already', self::refusal(
            static fn() => $file->place('covers/a.png', 'public'),
        ));
        self::assertStringContainsString('was never called', self::refusal($file->mustBeKept(...)));
        $file->undo();
        self::assertSame([], $this->kept());
    }

    #[DataProvider('drivers')]
    public function testARowThatFailedForAReasonThatMayPassIsTriedAgain(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $run = $this->boxart($admin, ['1'])->json('run');
        $later = $this->app->container->get(RunLater::class);
        $this->db->execute('alter table games rename to games_away');
        for ($try = 1; $try < 3; $try++) {
            try {
                $later->handle($run, 0);
                self::fail('The queue is to give it back.');
            } catch (\Throwable $error) {
                self::assertStringContainsString('games', $error->getMessage());
            }
            self::assertSame([$try, 'waiting'], $this->row($run));
        }
        $this->db->execute('alter table games_away rename to games');
        $later->handle($run, 0);
        self::assertSame([3, 'done'], $this->row($run));
        self::assertNotNull(Game::findOrFail(1)->boxart);
    }

    public function testARowIsLeftForAPersonOnceItsTriesAreOver(): void
    {
        $this->start();
        $run = $this->boxart($this->as('admin'), ['1'])->json('run');
        $this->db->table('deck_run_rows')->update(['tries' => 2]);
        $this->db->execute('alter table games rename to games_away');
        $this->app->container->get(RunLater::class)->handle($run, 0);
        $this->db->execute('alter table games_away rename to games');
        self::assertSame([3, 'failed'], $this->row($run));
    }

    public function testAWorkerThatWasHeldUpDoesNotSayHowTheNextOneDid(): void
    {
        $this->start();
        $run = $this->boxart($this->as('admin'), ['1'])->json('run');
        $runs = $this->app->container->get(Runs::class);
        self::assertSame(1, $runs->take($run, 0, 3));
        self::assertSame(2, $runs->take($run, 0, 3), 'The queue takes the first for dead.');
        $runs->ended($run, 0, 1, 'It was the first.');
        self::assertFalse($runs->putBack($run, 0, 1));
        self::assertSame([2, 'running'], $this->row($run));
        $runs->ended($run, 0, 2, null);
        self::assertSame([2, 'done'], $this->row($run));
    }

    #[DataProvider('drivers')]
    public function testWhatIsNotTheirsIsNeitherListedNorCounted(string $driver): void
    {
        $this->start($driver);
        $this->hiding(Games::class)->exchangeArray([1, 2, 3]);
        $admin = $this->as('admin');
        $all = Game::query()->count();
        [$keys] = $this->all($admin, '/admin/api/r/games');
        self::assertCount($all - 3, $keys);
        self::assertSame([], array_intersect(['1', '2', '3'], $keys));
        $this->db->table('games')->whereIn('id', [1, 2, 3])->update(['title' => 'Secret']);
        $found = $admin->get('/admin/api/r/games?q=Secret')->assertStatus(200);
        self::assertSame([[], null], [$found->json('rows'), $found->json('next')]);
        $admin->get('/admin/api/r/games/1')->assertStatus(404);
        $admin->get('/admin/api/r/games/1/edit')->assertStatus(404);
    }

    public function testAnAnswerIsNotGivenAgainOfWhatIsNotTheirsAnyMore(): void
    {
        $this->start();
        $hidden = $this->hiding(Games::class);
        $admin = $this->as('admin');
        $values = $admin->get('/admin/api/r/games/7/edit')->json('form.values');
        $sent = [
            'values' => [...$values, 'title' => 'Again'],
            'changed' => ['title'],
            'opened' => ['title' => $values['title']],
            'once' => self::press(),
        ];
        $first = $admin->patch('/admin/api/r/games/7', $sent)->assertStatus(200);
        self::assertSame($first->json(), $admin->patch('/admin/api/r/games/7', $sent)->assertStatus(200)->json());
        $run = $this->boxart($admin, ['3', '4'])->json('run');
        $this->app->container->get(RunLater::class)->handle($run, 0);
        self::assertSame('3', $admin->get("/admin/api/runs/{$run}")->json('failed.0.key'));

        $hidden->exchangeArray([3, 7]);
        $this->db->table('games')->where('id', 7)->update(['title' => 'Theirs now']);
        self::assertSame(
            ['message' => 'This was done before.'],
            $admin->patch('/admin/api/r/games/7', $sent)->assertStatus(200)->json(),
        );
        self::assertSame('Theirs now', Game::findOrFail(7)->title, 'It is not done again either.');
        self::assertSame(
            [['key' => '', 'title' => 'A row', 'message' => 'It is not yours to see any more.']],
            $admin->get("/admin/api/runs/{$run}")->assertStatus(200)->json('failed'),
        );

        $hidden->exchangeArray(['all']);
        $admin->patch('/admin/api/r/games/7', $sent)->assertStatus(404);
        $admin->get("/admin/api/runs/{$run}")->assertStatus(404);
    }

    public function testWhatOnePersonsScreenAsksIsNotDoneAsAnother(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $before = Player::findOrFail(2)->name;
        $values = $admin->get('/admin/api/r/players/2/edit')->json('form.values');
        $stale = $admin->withHeaders(['Deck-Person' => 'support']);
        $this->patch($stale, 'players/2', $values, ['name' => 'x'])->assertStatus(409);
        self::assertSame($before, Player::findOrFail(2)->name);
        $this->patch($admin->withHeaders(['Deck-Person' => 'admin']), 'players/2', $values, [
            'name' => 'x',
        ])->assertStatus(200);
    }

    /**
     * @param array<string, mixed> $opened
     * @param array<string, mixed> $changed
     */
    private function patch(Api $api, string $row, array $opened, array $changed): ApiResponse
    {
        return $api->patch("/admin/api/r/{$row}", [
            'values' => [...$opened, ...$changed],
            'changed' => array_keys($changed),
            'opened' => array_intersect_key($opened, $changed),
            'once' => self::press(),
        ]);
    }

    /**
     * @param list<string> $keys
     */
    private function boxart(Api $api, array $keys): ApiResponse
    {
        return $this->act($api, 'games.find-boxart', 'bulk', $keys)->assertStatus(200);
    }

    /**
     * @return array{int, string}
     */
    private function row(string $run): array
    {
        $row = $this->db->table('deck_run_rows')->where('run', $run)->first();
        return [(int) ($row['tries'] ?? -1), (string) ($row['state'] ?? '')];
    }

    private function file(): File
    {
        $files = $this->app->container->get(Files::class);
        $stream = new Factory()->createStream('bytes');
        $sent = new UploadedFile($stream, 5, UPLOAD_ERR_OK, 'a.png', 'image/png');
        return $files->take($sent, 'image/png', new Person('admin', 'Ada'), 'a form');
    }

    private function later(int $seconds): void
    {
        $clock = $this->app->container->get(Clock::class);
        self::assertInstanceOf(FrozenClock::class, $clock);
        $clock->advance("{$seconds} seconds");
    }

    /**
     * Lets rows of a resource be hidden from everyone, before anything is asked.
     *
     * @return \ArrayObject<int, int|string> The keys of those that are; "all" when nobody may even see the page.
     */
    private function hiding(string $resource): \ArrayObject
    {
        $hidden = new \ArrayObject();
        $access = $this->app->container->get(Access::class);
        $this->app->container->instance(Access::class, new class($access, $resource, $hidden) implements Access {
            public function __construct(
                private readonly Access $access,
                private readonly string $resource,
                private readonly \ArrayObject $hidden,
            ) {}

            public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
            {
                return $this->access->signIn($name, $password);
            }

            public function person(string $id): ?Person
            {
                return $this->access->person($id);
            }

            public function rows(Person $person, Resource $resource, ModelQuery $rows): void
            {
                foreach ($resource instanceof $this->resource ? $this->hidden : [] as $key) {
                    $rows->where('id', '<>', $key);
                }
            }

            public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
            {
                $isShut = $on instanceof $this->resource && in_array('all', $this->hidden->getArrayCopy(), true);
                return !$isShut && $this->access->may($person, $do, $on, $row);
            }
        });
        return $hidden;
    }

    private static function refusal(\Closure $do): string
    {
        try {
            $do();
        } catch (\LogicException $error) {
            return $error->getMessage();
        }
        self::fail('Nothing was refused.');
    }
}
