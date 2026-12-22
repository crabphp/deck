<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Console\Output;
use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Console\Console;
use Crab\Deck\Tests\Support\DemoTestCase;
use Crab\Testing\Api;
use Crab\Testing\ApiResponse;
use Crab\Testing\FrozenClock;
use Demo\Models\Cover;
use Demo\Models\Entry;
use Demo\Models\Kind;
use Demo\Models\Player;
use Demo\Models\Post;
use Demo\Models\Release;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Forms that are saved, with their files and the rows inside them: all of it or nothing.
 */
final class SaveTest extends DemoTestCase
{
    private const array POST = [
        'title' => 'A new post',
        'slug' => 'a-new-post',
        'summary' => '',
        'body' => '',
        'kind' => 'event',
        'section' => '',
        'is_published' => false,
        'published_at' => '',
        'cover' => [],
    ];

    #[DataProvider('drivers')]
    public function testANewRowIsWrittenWithWhatNobodyFillsIn(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $form = $admin->get('/admin/api/r/players/new')->assertStatus(200);
        self::assertSame(['New player', 'Create'], [$form->json('title'), $form->json('form.button')]);
        self::assertSame('free', $form->json('form.values.plan'));
        $done = $this->create($admin, 'players', [
            'name' => '  Grace  Hopper ',
            'email' => 'grace@example.com',
            'plan' => 'pro',
            'website' => '',
            'bio' => '',
            'is_verified' => true,
        ])->assertStatus(200);
        self::assertSame('Player created', $done->json('message'));
        $id = (int) substr((string) $done->json('to'), strlen('/r/players/'));
        $player = Player::findOrFail($id);
        self::assertSame(['Grace  Hopper', 'pro', null, true, []], [
            $player->name,
            $player->plan->value,
            $player->website,
            $player->is_verified,
            $player->settings,
        ]);
        self::assertSame(64, strlen($player->token));
        // What is hidden is in no form and in no answer.
        self::assertStringNotContainsString($player->token, $admin->get("/admin/api/r/players/{$id}/edit")->body());
    }

    #[DataProvider('drivers')]
    public function testOnlyWhatChangedIsWritten(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $values = $admin->get('/admin/api/r/players/2/edit')->assertStatus(200)->json('form.values');
        // Someone else changes another field while the form is open.
        $this->db->table('players')->where('id', 2)->update(['website' => 'https://example.com/theirs']);
        $done = $this->change($admin, 'players/2', [...$values, 'name' => 'Renamed'], ['name']);
        self::assertSame(['message' => 'Player saved', 'to' => '/r/players/2'], $done->assertStatus(200)->json());
        $player = Player::findOrFail(2);
        self::assertSame(['Renamed', 'https://example.com/theirs'], [$player->name, $player->website]);
        // A field that is not said to have changed is not written, whatever it holds.
        $this->change($admin, 'players/2', [...$values, 'name' => 'Again', 'plan' => 'pro'], ['name'])->assertStatus(
            200,
        );
        self::assertSame($player->plan, Player::findOrFail(2)->plan);
    }

    #[DataProvider('drivers')]
    public function testEveryRuleSaysWhatIsWrongAtItsField(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $taken = Player::findOrFail(3)->email;
        $errors = $this->create($admin, 'players', [
            'name' => '   ',
            'email' => $taken,
            'plan' => 'gold',
            'website' => 'javascript:alert(1)',
            'bio' => str_repeat('é', 2_001),
            'is_verified' => false,
        ])->assertStatus(422);
        self::assertSame('5 fields need another look.', $errors->json('error.message'));
        self::assertSame(
            [
                'name' => ['Name is required.'],
                'email' => ['Email is taken already.'],
                'plan' => ['Plan is not one of the choices there are now.'],
                'website' => ['Website must be a web address starting with http:// or https://.'],
                'bio' => ['Bio must have at most 2000 characters.'],
            ],
            $errors->json('error.fields'),
        );
        // A row's own value is not taken by another.
        $values = $admin->get('/admin/api/r/players/3/edit')->json('form.values');
        $this->change($admin, 'players/3', $values, ['email'])->assertStatus(200);
        $this
            ->change($admin, 'players/3', [...$values, 'email' => 'none'], ['email'])
            ->assertStatus(422)
            ->assertJson('error.fields.email.0', 'Email must be an email address.');
        $game = ['title' => 'x', 'system' => 'gba', 'player_id' => '1', 'sha1' => sha1('x'), 'size' => '1.5'];
        $this->create($admin, 'games', $game)->assertJson(
            'error.fields.size.0',
            'Size in bytes must be a whole number.',
        );
        $this->create($admin, 'games', [
            ...$game,
            'size' => '0',
        ])->assertJson('error.fields.size.0', 'Size in bytes must be at least 1.');
        $this->create($admin, 'games', [
            ...$game,
            'size' => '5',
            'player_id' => '999999',
        ])->assertJson('error.fields.player_id.0', 'Player is not one of the choices there are now.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<mixed>}>
     */
    public static function foreign(): iterable
    {
        yield 'a property that is no field' => [['token' => 'mine'], ['name']];
        yield 'one that says it changed' => [[], ['token']];
        yield 'the key' => [['id' => '9'], ['id']];
        yield 'a count' => [['games_count' => '9'], ['name']];
    }

    /**
     * @param array<string, mixed> $more
     * @param list<mixed> $changed
     */
    #[DataProvider('foreign')]
    public function testAFieldTheFormDoesNotHaveIsRefused(array $more, array $changed): void
    {
        $this->start();
        $admin = $this->as('admin');
        $before = $this->db->table('players')->find(2);
        $values = $admin->get('/admin/api/r/players/2/edit')->json('form.values');
        $this->change($admin, 'players/2', [...$values, 'name' => 'x', ...$more], $changed)->assertStatus(422);
        self::assertSame($before, $this->db->table('players')->find(2));
    }

    public function testWhatIsHiddenIsNotWrittenWhateverIsSentForIt(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $date = '2030-01-01T10:00';
        $this->create($admin, 'news', [
            ...self::POST,
            'section' => self::section(),
            'published_at' => $date,
        ])->assertStatus(200);
        $post = $this->post('a-new-post');
        self::assertNull($post->published_at, 'The date is hidden while the post is a draft.');
        self::assertSame('Ada Admin', $post->author);
        // Published, it needs a text, and the date is written.
        $values = $admin->get("/admin/api/r/news/{$post->id}/edit")->json('form.values');
        $values = [...$values, 'is_published' => true, 'published_at' => $date];
        $this
            ->change($admin, "news/{$post->id}", $values, ['is_published', 'published_at'])
            ->assertStatus(422)
            ->assertJson('error.fields', ['body' => ['Text is required.']]);
        $spaces = [...$values, 'body' => " \n\n\u{00A0} "];
        $this
            ->change($admin, "news/{$post->id}", $spaces, ['body', 'is_published', 'published_at'])
            ->assertStatus(422)
            ->assertJson('error.fields', ['body' => ['Text is required.']]);
        $this->change(
            $admin,
            "news/{$post->id}",
            [...$values, 'body' => 'Here'],
            ['is_published', 'published_at', 'body'],
        )->assertStatus(200);
        // Written at the panel's clock, seven hours ahead of the one it is kept by.
        self::assertSame('2030-01-01 03:00', $this->post('a-new-post')->published_at?->format('Y-m-d H:i'));
        // A draft again: the date stays as it was, as nobody could see it to take it away.
        $values = $admin->get("/admin/api/r/news/{$post->id}/edit")->json('form.values');
        $this->change(
            $admin,
            "news/{$post->id}",
            [...$values, 'is_published' => false, 'published_at' => ''],
            ['is_published', 'published_at'],
        )->assertStatus(200);
        self::assertNotNull($this->post('a-new-post')->published_at);
    }

    public function testWhoMayNotSavesNothing(): void
    {
        $this->start();
        $before = $this->db->table('players')->orderBy('id')->get();
        $support = $this->as('support');
        $values = $this->as('admin')->get('/admin/api/r/players/2/edit')->json('form.values');
        $this->change($support, 'players/2', [...$values, 'name' => 'x'], ['name'])->assertStatus(404);
        $this->change($support, 'games/2', ['title' => 'x'], ['title'])->assertStatus(404);
        $this->create($support, 'players', [...$values, 'email' => 'x@example.com'])->assertStatus(404);
        $this->change($this->visitor(), 'players/2', [...$values, 'name' => 'x'], ['name'])->assertStatus(401);
        $elsewhere = $this->as('admin')->withHeaders(['Sec-Fetch-Site' => 'cross-site']);
        $this->change($elsewhere, 'players/2', [...$values, 'name' => 'x'], ['name'])->assertStatus(403);
        // A resource that does not say it can be edited has no form at all.
        $this->change($this->as('admin'), 'saves/2', ['note' => 'x'], ['note'])->assertStatus(404);
        self::assertSame($before, $this->db->table('players')->orderBy('id')->get());
    }

    #[DataProvider('drivers')]
    public function testSavingTwiceByOnePressMakesOneRow(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $sent = ['values' => $this->entry(), 'changed' => [], 'once' => self::press()];
        $first = $admin->post('/admin/api/r/catalogue', $sent)->assertStatus(200);
        self::assertSame($first->json(), $admin->post('/admin/api/r/catalogue', $sent)->assertStatus(200)->json());
        self::assertSame(1, Entry::query()->where('slug', 'pixel-farm')->count());
    }

    #[DataProvider('drivers')]
    public function testTheRowsOfAFormAreAddedChangedAndDeletedWithIt(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $to = $this->create($admin, 'catalogue', $this->entry())->assertStatus(200)->json('to');
        $id = (int) basename((string) $to);
        $values = $admin->get("/admin/api{$to}/edit")->json('form.values');
        self::assertSame(['1.0', '1.1'], array_column(array_column($values['releases'], 'values'), 'version'));
        self::assertSame(['2', '3'], $values['tags']);
        [$first, $second] = $values['releases'];
        // The second takes what was the first's alone, which is deleted, and a new one is added.
        $second['values']['sha1'] = strtoupper($first['values']['sha1']);
        $new = ['values' => ['version' => '2.0', 'sha1' => $second['values']['sha1'], 'released_on' => '']];
        $this
            ->change($admin, "catalogue/{$id}", [...$values, 'releases' => [$second, $new]], ['releases'])
            ->assertStatus(422)
            ->assertJson('error.fields', ['releases.1.sha1' => ['SHA-1 is in this form twice.']]);
        self::assertCount(2, $this->releases($id));
        $new['values']['sha1'] = sha1('2.0');
        $new['values']['released_on'] = '2024-02-29';
        $this->change(
            $admin,
            "catalogue/{$id}",
            [...$values, 'releases' => [$second, $new], 'tags' => ['1']],
            [
                'releases',
                'tags',
            ],
        )->assertStatus(200);
        $releases = $this->releases($id);
        self::assertSame(['1.1', '2.0'], array_column($releases, 'version'));
        self::assertSame((int) $second['key'], (int) $releases[0]->id);
        self::assertSame($first['values']['sha1'], $releases[0]->sha1);
        self::assertSame('2024-02-29', $releases[1]->released_on?->format('Y-m-d'));
        self::assertSame(['1'], $admin->get("/admin/api{$to}/edit")->json('form.values.tags'));
        // None is one too few.
        $this
            ->change($admin, "catalogue/{$id}", [...$values, 'releases' => []], ['releases'])
            ->assertStatus(422)
            ->assertJson('error.fields', ['releases' => ['Releases is required.']]);
    }

    #[DataProvider('drivers')]
    public function testTwoWhoEditTheSameRowsLoseNothingOfEachOther(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $to = (string) $this->create($admin, 'catalogue', $this->entry())->json('to');
        $id = (int) basename($to);
        $at = "catalogue/{$id}";
        $values = $admin->get("/admin/api{$to}/edit")->json('form.values');
        $opened = $values['releases'];
        [$first, $second] = $opened;
        $row = static fn(string $version): array => [
            'values' => ['version' => $version, 'sha1' => sha1($version), 'released_on' => ''],
        ];
        // Another adds one and changes the first, while this form is open.
        $theirs = $first;
        $theirs['values']['version'] = '1.0a';
        $this->change(
            $admin,
            $at,
            [...$values, 'releases' => [$theirs, $second, $row('3.0')]],
            ['releases'],
        )->assertStatus(200);
        // This one gives the first a date, takes the second away and adds one.
        $first['values']['released_on'] = '2021-05-06';
        $this->change(
            $admin,
            $at,
            [...$values, 'releases' => [$first, $row('2.0')]],
            ['releases'],
            ['releases' => $opened],
        )->assertStatus(200);
        $releases = $this->releases($id);
        self::assertSame(['1.0a', '3.0', '2.0'], array_column($releases, 'version'));
        self::assertSame('2021-05-06', $releases[0]->released_on?->format('Y-m-d'));
        // What another took meanwhile is taken, though it is not in this form.
        $this
            ->change(
                $admin,
                $at,
                [...$values, 'releases' => [$first, $row('3.0')]],
                ['releases'],
                ['releases' => $opened],
            )
            ->assertStatus(422)
            ->assertJson('error.fields', ['releases.1.sha1' => ['SHA-1 is taken already.']]);
        // The second is gone by now. Kept in this form it is said, and taken away here too it is no trouble.
        $this
            ->change($admin, $at, [...$values, 'releases' => $opened], ['releases'], ['releases' => $opened])
            ->assertStatus(422)
            ->assertJson('error.fields', ['releases.1.version' => [
                'This row was deleted by someone else meanwhile. Take it away here too, or add it anew.',
            ]]);
        $this->change(
            $admin,
            $at,
            [...$values, 'releases' => [$opened[0]]],
            ['releases'],
            ['releases' => $opened],
        )->assertStatus(200);
        self::assertSame(['1.0a', '3.0', '2.0'], array_column($this->releases($id), 'version'));
    }

    public function testWhatARepeaterHeldIsAskedForAndIsNoWayToOtherRows(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $values = $admin->get('/admin/api/r/catalogue/1/edit')->json('form.values');
        $before = $this->db->table('releases')->orderBy('id')->get();
        $other = (string) $this->db->first('select id from releases where entry_id = 2')['id'];
        $send = static fn(array $opened): ApiResponse => $admin->patch('/admin/api/r/catalogue/1', [
            'values' => $values,
            'changed' => ['releases'],
            'once' => self::press(),
            ...$opened,
        ]);
        $send([])->assertStatus(422);
        $send(['opened' => 'x'])->assertStatus(422);
        $send(['opened' => ['releases' => 'x']])->assertStatus(422);
        $send(['opened' => ['releases' => []]])->assertStatus(422);
        // One named as taken away that is another entry's stays where it is.
        $send([
            'opened' => ['releases' => [...$values['releases'], [...$values['releases'][0], 'key' => $other]]],
        ])->assertStatus(200);
        self::assertSame($before, $this->db->table('releases')->orderBy('id')->get());
    }

    public function testWhatNobodySavedIsClearedByTheClockToo(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $this->picture($admin, 'catalogue', 'boxart');
        $clean = function (): string {
            $out = fopen('php://memory', 'w+');
            self::assertIsResource($out);
            self::assertSame(0, $this->app->container->get(Console::class)->run(
                ['deck:clean'],
                new Output($out, $out),
            ));
            return (string) stream_get_contents($out, offset: 0);
        };
        self::assertStringContainsString('Cleared 0 files, 0 sessions', $clean());
        self::assertCount(1, $this->kept('files/deck-waiting'));
        $this->app->container->get(Clock::class)->advance('3601 seconds');
        self::assertStringContainsString('Cleared 1 files', $clean());
        self::assertSame([], $this->kept('files/deck-waiting'));
        self::assertSame([], $this->db->table('deck_files')->get());
    }

    /**
     * @return iterable<string, array{\Closure(list<array<string, mixed>>, int): mixed}>
     */
    public static function rowsThatAreRefused(): iterable
    {
        $row = ['version' => '1', 'sha1' => str_repeat('a', 40), 'released_on' => ''];
        yield 'another one\'s row' => [
            static fn(array $rows, int $other): array => [['key' => (string) $other, 'values' => $row]],
        ];
        yield 'a field it does not have' => [
            static fn(array $rows): array => [['values' => [...$row, 'entry_id' => '1']]],
        ];
        yield 'one row twice' => [static fn(array $rows): array => [$rows[0], $rows[0]]];
        yield 'a row that is text' => [static fn(): array => ['x']];
        yield 'no list' => [static fn(): string => 'x'];
        yield 'something beside the values' => [static fn(): array => [['values' => $row, 'entry_id' => '1']]];
        yield 'too many' => [static fn(): array => array_fill(0, 201, ['values' => $row])];
    }

    #[DataProvider('rowsThatAreRefused')]
    public function testNoOtherRowIsReachedThroughARepeater(\Closure $rows): void
    {
        $this->start();
        $admin = $this->as('admin');
        $values = $admin->get('/admin/api/r/catalogue/1/edit')->json('form.values');
        $before = $this->db->table('releases')->orderBy('id')->get();
        $other = (int) $this->db->first('select id from releases where entry_id = 2')['id'];
        $this->change(
            $admin,
            'catalogue/1',
            [...$values, 'releases' => $rows($values['releases'], $other)],
            ['releases'],
        )->assertStatus(422);
        self::assertSame($before, $this->db->table('releases')->orderBy('id')->get());
    }

    #[DataProvider('drivers')]
    public function testAFileIsKeptWithItsRowAndTheOldOneGoesAfter(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $file = $this->picture($admin, 'catalogue', 'boxart');
        self::assertSame(['a.png', true], [$file['name'], str_starts_with($file['image'], '/admin/api/file?id=')]);
        self::assertSame(self::png(), $admin->get($file['image'])->assertStatus(200)->body());
        self::assertSame([], $this->kept(), 'It only waits.');
        $to = $this->create($admin, 'catalogue', [...$this->entry(), 'boxart' => [$file['id']]])->json('to');
        $first = $this->kept();
        self::assertCount(1, $first);
        self::assertMatchesRegularExpression('#^boxarts/[0-9a-f]{32}\.png$#', $first[0]);
        self::assertSame([], $this->kept('files/deck-waiting'), 'It waits no more.');
        $form = $admin->get("/admin/api{$to}/edit");
        [$id] = $form->json('form.values.boxart');
        $held = $form->json("form.files.{$id}");
        self::assertSame(basename($first[0]), $held['name']);
        self::assertStringNotContainsString('boxarts/', $form->body(), 'Where it is, is not told.');
        self::assertSame(self::png(), $admin->get($held['image'])->assertStatus(200)->body());
        self::assertSame(404, $this->as('support')->get($held['image'])->status);
        // Left as it is, nothing happens to it, even when it is said to have changed.
        $values = $form->json('form.values');
        $address = substr((string) $to, strlen('/r/'));
        $this->change($admin, $address, $values, ['boxart'])->assertStatus(200);
        self::assertSame($first, $this->kept());
        // Another one takes its place.
        $second = $this->picture($admin, 'catalogue', 'boxart');
        $this->change($admin, $address, [...$values, 'boxart' => [$second['id']]], ['boxart'])->assertStatus(200);
        self::assertCount(1, $this->kept());
        self::assertNotSame($first, $this->kept());
        // Taken away, and with the row.
        $this->change($admin, $address, [...$values, 'boxart' => []], ['boxart'])->assertStatus(200);
        self::assertSame([], $this->kept());
        $third = $this->picture($admin, 'catalogue', 'boxart');
        $this->change($admin, $address, [...$values, 'boxart' => [$third['id']]], ['boxart'])->assertStatus(200);
        self::assertCount(1, $this->kept());
        $admin->delete("/admin/api{$to}")->assertStatus(200);
        self::assertSame([], $this->kept());
    }

    #[DataProvider('drivers')]
    public function testAFileWithARowOfItsOwnIsKeptByTheApplicationsClass(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $file = $this->picture($admin, 'news', 'cover');
        $values = [...self::POST, 'section' => self::section()];
        $to = $this
            ->create($admin, 'news', [...$values, 'cover' => [$file['id']]])
            ->assertStatus(200)
            ->json('to');
        $post = $this->post('a-new-post');
        $cover = Cover::query()->where('post_id', $post->id)->first();
        self::assertSame(['a.png', strlen(self::png())], [$cover?->name, $cover?->size]);
        self::assertSame([$cover?->path], $this->kept());
        $form = $admin->get("/admin/api{$to}/edit");
        self::assertSame("/files/{$cover?->path}", array_values($form->json('form.files'))[0]['image']);
        $this->change(
            $admin,
            "news/{$post->id}",
            [...$form->json('form.values'), 'cover' => []],
            ['cover'],
        )->assertStatus(200);
        self::assertSame([], $this->kept());
        self::assertSame(0, Cover::query()->count());
    }

    /**
     * @return iterable<string, array{\Closure(): string, string}>
     */
    public static function filesThatAreRefused(): iterable
    {
        yield 'a script that says it is a picture' => [static fn(): string => '<?php echo 1;', 'must be a picture'];
        yield 'a drawing that may hold a script' => [
            static fn(): string => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'must be a picture',
        ];
        yield 'nothing' => [static fn(): string => '', 'is empty'];
        yield 'one that is too large' => [
            static fn(): string => self::png() . str_repeat("\0", 5 * 1_048_576),
            'is larger than 5.0 MB',
        ];
        yield 'one of more pixels than a page could show' => [
            static fn(): string => self::png(60_000, 60_000),
            'is 60000 × 60000 pixels',
        ];
        yield 'a picture of no size' => [static fn(): string => self::png(0, 0), 'cannot be read'];
    }

    #[DataProvider('filesThatAreRefused')]
    public function testAFileIsToldByItsBytes(\Closure $bytes, string $words): void
    {
        $this->start();
        $admin = $this->as('admin');
        $answer = $this->send($admin, $bytes(), ['resource' => 'catalogue', 'field' => 'boxart']);
        self::assertStringContainsString($words, (string) $answer->assertStatus(422)->json('error.message'));
        self::assertSame([], $this->kept('files/deck-waiting'));
        self::assertSame(0, $this->db->table('deck_files')->count());
    }

    public function testAFileIsOfWhoSentItAndForTheFieldItWasSentFor(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $support = $this->as('support');
        self::assertSame(401, $this->send($this->visitor(), self::png(), [
            'resource' => 'news',
            'field' => 'cover',
        ])->status);
        self::assertSame(404, $this->send($support, self::png(), ['resource' => 'news', 'field' => 'cover'])->status);
        self::assertSame(422, $this->send($admin, self::png(), ['resource' => 'news', 'field' => 'title'])->status);
        self::assertSame(422, $this->send($admin, self::png(), ['resource' => 'news', 'field' => 'none'])->status);
        $file = $this->picture($admin, 'catalogue', 'boxart');
        self::assertSame(404, $support->get($file['image'])->status);
        self::assertSame(401, $this->visitor()->get($file['image'])->status);
        $gone = 'is no longer here';
        // Sent for a boxart of at most 5 MB, it is no cover.
        $values = [...self::POST, 'section' => self::section()];
        $answer = $this->create($admin, 'news', [...$values, 'cover' => [$file['id']]])->assertStatus(422);
        self::assertStringContainsString($gone, (string) $answer->json('error.fields.cover.0'));
        // Another person's.
        $this->db->table('deck_files')->update(['person' => 'support']);
        $answer = $this->create($admin, 'catalogue', [...$this->entry(), 'boxart' => [$file['id']]])->assertStatus(422);
        self::assertStringContainsString($gone, (string) $answer->json('error.fields.boxart.0'));
        // The file of another row, by the name a form knows it by.
        $this->db->table('deck_files')->update(['person' => 'admin']);
        $this->create($admin, 'catalogue', [...$this->entry(), 'boxart' => [$file['id']]])->assertStatus(200);
        $held = $admin->get("/admin/api/r/catalogue/{$this->entryId()}/edit")->json('form.values.boxart.0');
        $first = $admin->get('/admin/api/r/catalogue/1/edit')->json('form.values');
        $this->change($admin, 'catalogue/1', [...$first, 'boxart' => [$held]], ['boxart'])->assertStatus(422);
        foreach (['../../deck.sqlite', 'kept-none', ['a' => 'b'], [1], ['x', 'y']] as $none) {
            $sent = [...$first, 'boxart' => is_array($none) ? $none : [$none]];
            $this->change($admin, 'catalogue/1', $sent, ['boxart'])->assertStatus(422);
        }
    }

    public function testAFileWaitsAnHourAndIsClearedAway(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $file = $this->picture($admin, 'catalogue', 'boxart');
        self::assertCount(1, $this->kept('files/deck-waiting'));
        $clock = $this->app->container->get(Clock::class);
        self::assertInstanceOf(FrozenClock::class, $clock);
        $clock->advance('3601 seconds');
        $answer = $this->create($admin, 'catalogue', [...$this->entry(), 'boxart' => [$file['id']]])->assertStatus(422);
        self::assertStringContainsString('Choose it again', (string) $answer->json('error.fields.boxart.0'));
        self::assertSame(404, $admin->get($file['image'])->status);
        $next = $this->picture($admin, 'catalogue', 'boxart');
        self::assertSame([$next['id']], $this->kept('files/deck-waiting'), 'The next one clears it away.');
    }

    /**
     * The old picture cannot be taken away once all is saved: that is no reason to take away the new one.
     */
    #[DataProvider('drivers')]
    public function testWhatFailsAfterASaveDoesNotUndoIt(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $values = [...self::POST, 'section' => self::section()];
        $first = $this->picture($admin, 'news', 'cover');
        $to = $this->create($admin, 'news', [...$values, 'cover' => [$first['id']]])->json('to');
        $post = $this->post('a-new-post');
        // It is where nothing can be deleted.
        mkdir("{$this->folder}/public/locked");
        file_put_contents("{$this->folder}/public/locked/a.png", self::png());
        chmod("{$this->folder}/public/locked", 0o555);
        $this->db->table('covers')->where('post_id', $post->id)->update(['path' => 'locked/a.png']);
        $second = $this->picture($admin, 'news', 'cover');
        $form = $admin->get("/admin/api{$to}/edit");
        $this->change(
            $admin,
            "news/{$post->id}",
            [...$form->json('form.values'), 'cover' => [$second['id']]],
            ['cover'],
        )->assertStatus(200);
        $cover = Cover::query()->where('post_id', $post->id)->first();
        self::assertNotNull($cover);
        self::assertFileExists("{$this->folder}/public/{$cover->path}");
        self::assertNotSame('locked/a.png', $cover->path);
        chmod("{$this->folder}/public/locked", 0o755);
    }

    /**
     * The last thing that is written fails, after the row, its releases, its links and its file.
     */
    #[DataProvider('drivers')]
    public function testAFailureInTheMiddleLeavesNothingHalfDone(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $file = $this->picture($admin, 'catalogue', 'boxart');
        $to = $this
            ->create($admin, 'catalogue', [...$this->entry(), 'boxart' => [$file['id']]])
            ->assertStatus(200)
            ->json('to');
        $form = $admin->get("/admin/api{$to}/edit");
        $kept = $this->kept();
        $before = $this->catalogue();
        $new = $this->picture($admin, 'catalogue', 'boxart');
        $this->db->execute('alter table entry_tag rename to entry_tag_away');
        $press = self::press();
        $sent = [
            'values' => [
                ...$form->json('form.values'),
                'name' => 'Changed',
                'boxart' => [$new['id']],
                'releases' => [['values' => ['version' => '9', 'sha1' => sha1('9'), 'released_on' => '']]],
                'tags' => ['1'],
            ],
            'changed' => ['name', 'boxart', 'releases', 'tags'],
            'opened' => array_intersect_key(
                $form->json('form.values'),
                array_flip(['name', 'boxart', 'releases', 'tags']),
            ),
            'once' => $press,
        ];
        $admin->patch("/admin/api{$to}", $sent)->assertStatus(500);
        $this->db->execute('alter table entry_tag_away rename to entry_tag');
        self::assertSame($before, $this->catalogue());
        self::assertSame($kept, $this->kept(), 'The old file is there, and no new one that no row knows of.');
        // Nothing is lost: the same press goes through once the trouble is over, with the file that still waits.
        $admin->patch("/admin/api{$to}", $sent)->assertStatus(200);
        self::assertCount(1, $this->kept());
        self::assertNotSame($kept, $this->kept());
        self::assertSame('Changed', Entry::findOrFail((int) basename((string) $to))->name);
    }

    public function testASelectOfManyIsSearchedAndSaysWhatIsChosen(): void
    {
        $this->start(of: 5);
        $admin = $this->as('admin');
        $form = $admin->get('/admin/api/r/games/7/edit');
        $field = array_find($form->json('blocks.0.in'), static fn(array $one): bool => $one['name'] === 'player_id');
        self::assertTrue($field['search']);
        self::assertArrayNotHasKey('options', $field);
        $owner = $form->json('form.values.player_id');
        self::assertSame($owner, $form->json('form.state.options.player_id.0.value'));
        $address = '/admin/api/options?resource=games&key=7&field=player_id&q=';
        $found = $admin
            ->get($address . rawurlencode('-4@ example'))
            ->assertStatus(200)
            ->json('options');
        self::assertSame(['4'], array_column($found, 'value'));
        // "100%_real" is the only one with that letter in it.
        self::assertSame(['10'], array_column($admin->get($address . rawurlencode('%'))->json('options'), 'value'));
        self::assertLessThanOrEqual(50, count($admin->get($address)->json('options')));
        self::assertSame(404, $this->as('support')->get($address)->status);
        self::assertSame(401, $this->visitor()->get($address)->status);
        foreach (['title', 'token', 'none', 'releases.sha1'] as $field) {
            self::assertSame(
                422,
                $admin->get("/admin/api/options?resource=games&key=7&field={$field}")->status,
                $field,
            );
        }
    }

    public function testAColumnThatIsTooShortIsSaidAtItsField(): void
    {
        if (getenv('CRAB_TEST_MYSQL_DSN') === false) {
            self::markTestSkipped('SQLite keeps a text of any length.');
        }
        $this->start('mysql');
        $this->db->table('players')->update(['bio' => null]);
        $this->db->execute('alter table players modify bio varchar(20)');
        $admin = $this->as('admin');
        $values = $admin->get('/admin/api/r/players/2/edit')->json('form.values');
        $answer = $this->change($admin, 'players/2', [...$values, 'bio' => str_repeat('x', 100)], ['bio']);
        $answer->assertStatus(422)->assertJson('error.fields.bio.0', 'Bio is longer than can be kept.');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function create(Api $api, string $resource, array $values): ApiResponse
    {
        return $api->post("/admin/api/r/{$resource}", ['values' => $values, 'changed' => [], 'once' => self::press()]);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<mixed> $changed
     */
    private function change(Api $api, string $row, array $values, array $changed, ?array $opened = null): ApiResponse
    {
        return $api->patch("/admin/api/r/{$row}", [
            'values' => $values,
            'changed' => $changed,
            'opened' => $opened ?? $this->opened($api, $row, $changed),
            'once' => self::press(),
        ]);
    }

    /**
     * What these fields hold now, as if the form had just been opened.
     *
     * @param list<mixed> $changed
     * @return array<string, mixed>
     */
    private function opened(Api $api, string $row, array $changed): array
    {
        $form = $api->get("/admin/api/r/{$row}/edit");
        return (
            $form->status === 200
                ? array_intersect_key($form->json('form.values'), array_flip(array_filter($changed, is_string(...))))
                : []
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(): array
    {
        return [
            'name' => 'Pixel Farm',
            'slug' => 'pixel-farm',
            'system' => 'gba',
            'about' => '',
            'releases' => [
                ['values' => ['version' => '1.0', 'sha1' => sha1('1.0'), 'released_on' => '2020-01-31']],
                ['values' => ['version' => '1.1', 'sha1' => sha1('1.1'), 'released_on' => '']],
            ],
            'boxart' => [],
            'tags' => ['2', '3'],
            'player_id' => '',
        ];
    }

    private function entryId(): int
    {
        return (int) Entry::query()->where('slug', 'pixel-farm')->first()?->id;
    }

    /**
     * @return list<Release>
     */
    private function releases(int $entry): array
    {
        return Release::query()->where('entry_id', $entry)->orderBy('id')->get();
    }

    private function post(string $slug): Post
    {
        $post = Post::query()->where('slug', $slug)->first();
        self::assertInstanceOf(Post::class, $post);
        return $post;
    }

    private function catalogue(): string
    {
        return serialize([
            $this->db->table('catalogue')->orderBy('id')->get(),
            $this->db->table('releases')->orderBy('id')->get(),
            $this->db->table('entry_tag')->orderBy('entry_id')->orderBy('tag_id')->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function picture(Api $api, string $resource, string $field): array
    {
        return $this->send($api, self::png(), ['resource' => $resource, 'field' => $field])->assertStatus(200)->json();
    }

    private static function section(): string
    {
        return (string) array_key_first(Kind::Event->sections());
    }

    /**
     * A picture of one colour, of which only the head says how large it is.
     */
    private static function png(int $width = 2, int $height = 2): string
    {
        $chunk = static fn(string $type, string $data): string => (
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data))
        );
        return (
            "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress(str_repeat("\0\0\0", 2)))
            . $chunk('IEND', '')
        );
    }
}
