<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Contracts\Events\Dispatcher;
use Crab\Deck\Action\RunLater;
use Crab\Deck\Changed;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Panel;
use Crab\Deck\Resource;
use Crab\Deck\Table\Related;
use Crab\Deck\Tests\Support\DemoTestCase;
use Demo\Admin\Games;
use Demo\Admin\Players;
use Demo\Admin\Saves;
use Demo\Admin\Tickets;
use Demo\Models\Game;
use Demo\Models\Player;
use Demo\Models\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What is done to rows, by whom, and what is said of it: the demo's actions.
 */
final class ActTest extends DemoTestCase
{
    #[DataProvider('drivers')]
    public function testAnActionIsDoneToOneRowAndSaysSo(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $told = new \ArrayObject();
        $this->app->container->get(Dispatcher::class)->listen(Changed::class, static function (Changed $changed) use (
            $told,
        ): void {
            $told[] = $changed;
        });
        $this->player(7, ['plan' => 'free', 'banned_at' => null]);
        $dialog = $admin->get('/admin/api/act?resource=players&action=ban&at=page&key=7')->assertStatus(200);
        self::assertSame('Ban this player?', $dialog->json('title'));
        self::assertSame(
            ['resource', 'key', 'action', 'at', 'button', 'values', 'state'],
            array_keys($dialog->json('form')),
        );
        self::assertSame(
            ['message' => 'Player banned'],
            $this->act($admin, 'players.ban', 'page', ['7'], ['reason' => ' Sold copies. '])->assertStatus(200)->json(),
        );
        $player = Player::findOrFail(7);
        self::assertSame('Sold copies.', $player->ban_reason);
        self::assertSame(self::NOW, $player->banned_at?->format('Y-m-d H:i:s'));
        self::assertEquals([new Changed($told[0]->person, 'ban', \Demo\Admin\Players::class, 7, $player->name, [
            'reason' => 'Sold copies.',
        ])], $told->getArrayCopy());
        self::assertSame('admin', $told[0]->person->id);
        // What can be done now is something else.
        $acts = array_column($admin->get('/admin/api/r/players/7')->json('actions'), 'name');
        self::assertSame(['edit', 'unban'], $acts);
    }

    public function testWhatChangedSinceItWasShownIsNotDone(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $this->player(7, ['plan' => 'free', 'banned_at' => null]);
        $admin->get('/admin/api/act?resource=players&action=ban&at=row&key=7')->assertStatus(200);
        // Another person was quicker.
        $this->player(7, ['banned_at' => '2026-12-22 11:59:00', 'ban_reason' => 'first']);
        $this->act($admin, 'players.ban', 'row', ['7'], ['reason' => 'second'])->assertStatus(409);
        $admin->get('/admin/api/act?resource=players&action=ban&at=row&key=7')->assertStatus(409);
        self::assertSame('first', Player::findOrFail(7)->ban_reason);
    }

    public function testOfSeveralEachIsAskedAndTheOthersGoOn(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $this->player(5, ['plan' => 'free', 'banned_at' => null]);
        $this->player(6, ['plan' => 'pro', 'banned_at' => null, 'name' => 'Pro']);
        $this->player(7, ['plan' => 'free', 'banned_at' => '2026-12-01 10:00:00', 'name' => 'Banned']);
        $done = $this->act($admin, 'players.ban', 'bulk', ['5', '6', '7', '999'], ['reason' => ''])->assertStatus(200);
        self::assertSame('Ban: done for 1 of 4 players.', $done->json('message'));
        $failed = array_column($done->json('failed'), 'message', 'title');
        self::assertSame(['Banned', 'Player 999', 'Pro'], self::sorted(array_keys($failed)));
        self::assertStringContainsString('something changed', $failed['Banned']);
        self::assertStringContainsString('no player with this key', $failed['Player 999']);
        self::assertStringContainsString('pays for Pro', $failed['Pro']);
        self::assertNotNull(Player::findOrFail(5)->banned_at);
        self::assertNull(Player::findOrFail(6)->banned_at);
    }

    public function testAnErrorUnderAFieldOfOneRowIsTheAnswer(): void
    {
        $this->start();
        $this->player(6, ['plan' => 'pro', 'banned_at' => null]);
        $answer = $this->act($this->as('admin'), 'players.ban', 'page', ['6'], ['reason' => '  '])->assertStatus(422);
        self::assertSame(
            ['reason' => ['Say why: this player pays for Pro, and will ask.']],
            $answer->json('error.fields'),
        );
        self::assertNull(Player::findOrFail(6)->banned_at);
    }

    public function testPressedTwiceItIsDoneOnce(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $ticket = $this->openTicket();
        $before = $this->rowsIn('replies');
        $press = self::press();
        $sent = ['once' => $press];
        $values = ['body' => 'Try again now.', 'close' => false];
        $first = $this->act($admin, 'tickets.reply', 'row', [$ticket], $values, $sent)->assertStatus(200);
        $second = $this->act($admin, 'tickets.reply', 'row', [$ticket], $values, $sent)->assertStatus(200);
        self::assertSame($first->json(), $second->json());
        self::assertSame($before + 1, $this->rowsIn('replies'));
        // The same press with something else in it is no second try.
        $this->act(
            $admin,
            'tickets.reply',
            'row',
            [$ticket],
            ['body' => 'Other', 'close' => false],
            $sent,
        )->assertStatus(422);
        // Another person's press of the same name is their own.
        $this->act($this->as('support'), 'tickets.reply', 'row', [$ticket], $values, $sent)->assertStatus(200);
        self::assertSame($before + 2, $this->rowsIn('replies'));
        // What was refused was not done, so the same press may go on once it is put right.
        $again = ['once' => self::press()];
        $this->act($admin, 'tickets.reply', 'row', [$ticket], ['body' => '', 'close' => false], $again)->assertStatus(
            422,
        );
        $this->act($admin, 'tickets.reply', 'row', [$ticket], $values, $again)->assertStatus(200);
        foreach ([null, '', 'short', str_repeat('a', 65), 'with a space in it!', 7] as $none) {
            $this->act($admin, 'tickets.reply', 'row', [$ticket], $values, ['once' => $none])->assertStatus(422);
        }
        self::assertSame($before + 3, $this->rowsIn('replies'));
    }

    /**
     * @return iterable<string, array{string, string, string, int, int}>
     */
    public static function doings(): iterable
    {
        // The action, where, the row, and what support and admin are answered.
        yield 'ban on a row' => ['players.ban', 'row', '7', 404, 200];
        yield 'ban on a page' => ['players.ban', 'page', '7', 404, 200];
        yield 'ban many' => ['players.ban', 'bulk', '7', 404, 200];
        yield 'forget settings, in a section' => ['players.forget-settings', 'page', '7', 404, 200];
        yield 'reply' => ['tickets.reply', 'page', 'open', 200, 200];
        yield 'close' => ['tickets.close', 'row', 'open', 200, 200];
        yield 'delete a game' => ['games.delete', 'page', '7', 404, 200];
        yield 'delete many games' => ['games.delete', 'bulk', '7', 404, 200];
        yield 'find boxart' => ['games.find-boxart', 'bulk', '7', 404, 200];
        yield 'an action that is none' => ['players.promote', 'row', '7', 404, 404];
        yield 'one that is elsewhere' => ['players.ban', 'header', '', 404, 404];
        yield 'one of a section, asked for on a row' => ['players.forget-settings', 'row', '7', 404, 404];
        yield 'a resource that is none' => ['staff.ban', 'row', '7', 404, 404];
    }

    #[DataProvider('doings')]
    public function testWhoMayNotIsAnsweredAsIfItWereNotThere(
        string $action,
        string $at,
        string $key,
        int $support,
        int $admin,
    ): void {
        $this->start();
        $this->player(7, ['plan' => 'free', 'banned_at' => null]);
        $key = $key === 'open' ? $this->openTicket() : $key;
        $keys = $key === '' ? [] : [$key];
        $values = match ($action) {
            'players.ban' => ['reason' => 'x'],
            'tickets.reply' => ['body' => 'x', 'close' => false],
            default => [],
        };
        $before = $this->everything();
        self::assertSame(401, $this->act($this->visitor(), $action, $at, $keys, $values)->status);
        $elsewhere = $this->as('admin')->withHeaders(['Sec-Fetch-Site' => 'cross-site']);
        self::assertSame(403, $this->act($elsewhere, $action, $at, $keys, $values)->status);
        self::assertSame($before, $this->everything(), 'Nothing is done for nobody, nor from another site.');
        self::assertSame($support, $this->act($this->as('support'), $action, $at, $keys, $values)->status);
        if ($support !== 200) {
            self::assertSame($before, $this->everything(), 'Nothing is done for who may not.');
        }
        if ($action !== 'tickets.close') {
            self::assertSame($admin, $this->act($this->as('admin'), $action, $at, $keys, $values)->status);
        }
    }

    public function testNothingOfAnActionIsShownToWhoMayNot(): void
    {
        $this->start();
        $support = $this->as('support');
        $list = $support->get('/admin/api/r/players');
        self::assertSame([[], [], []], [$list->json('actions'), $list->json('bulk'), $list->json('header')]);
        self::assertSame([], $list->json('rows.0.can'));
        $page = $support->get('/admin/api/r/players/1');
        self::assertSame([], $page->json('actions'));
        self::assertStringNotContainsString('"actions":[{', $page->body());
        self::assertSame(
            ['reply', 'close', 'reopen'],
            array_column($support->get('/admin/api/r/tickets')->json('actions'), 'name'),
        );
        foreach (['/admin/api/r/players/new', '/admin/api/r/players/7/edit', '/admin/api/r/games/7/edit'] as $address) {
            self::assertSame(404, $support->get($address)->status, $address);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        yield 'no rows' => [['keys' => []]];
        yield 'two for one' => [['keys' => ['7', '8']]];
        yield 'a key that is a number' => [['keys' => [7]]];
        yield 'keys by name' => [['keys' => ['a' => '7']]];
        yield 'a field it does not have' => [['values' => ['reason' => 'x', 'plan' => 'pro']]];
        yield 'values that are a list' => [['values' => ['x']]];
        yield 'a place that is none' => [['at' => 'top']];
        yield 'a list without its row' => [['part' => '3.0']];
        yield 'something else' => [['admin' => true]];
        yield 'the same row twice' => [['at' => 'bulk', 'keys' => ['7', '7']]];
        yield 'more than a page has' => [['at' => 'bulk', 'keys' => array_map(strval(...), range(1, 201))]];
    }

    /**
     * @param array<string, mixed> $sent
     */
    #[DataProvider('refused')]
    public function testWhatIsNotDescribedIsRefused(array $sent): void
    {
        $this->start();
        $this->player(7, ['plan' => 'free', 'banned_at' => null]);
        $before = $this->everything();
        $admin = $this->as('admin');
        $this->act($admin, 'players.ban', 'row', ['7'], ['reason' => 'x'], $sent)->assertStatus(422);
        self::assertSame($before, $this->everything());
    }

    public function testAnActionOfAListInsideAPageIsForItsRowsAlone(): void
    {
        $this->start();
        $this->owners();
        $admin = $this->as('admin');
        $part = '0';
        $mine = (string) $this->db->first('select min(id) as id from games where player_id = 1')['id'];
        $other = (string) $this->db->first('select min(id) as id from games where player_id <> 1')['id'];
        $in = ['owner' => '1', 'part' => $part];
        $list = $admin->get("/admin/api/part?resource=owners&key=1&id={$part}");
        self::assertSame(['create'], array_column($list->json('header'), 'name'));
        // A row of someone else's is not in this list, though it is one of the resource's.
        $this->act($admin, 'owners.delete', 'bulk', [$other], [], $in)->assertStatus(200)->assertJson(
            'failed.0.key',
            $other,
        );
        self::assertNotNull(Game::find((int) $other));
        $this->act($admin, 'owners.delete', 'bulk', [$mine], [], $in)->assertStatus(200);
        self::assertNull(Game::find((int) $mine));
        $this->act($admin, 'owners.delete', 'bulk', [$mine], [], ['owner' => '1', 'part' => '9'])->assertStatus(404);
        $this->act($this->as('support'), 'owners.delete', 'bulk', [$other], [], $in)->assertStatus(404);
    }

    public function testARowMadeInAListInsideAPageBelongsToThatPage(): void
    {
        $this->start();
        $this->owners();
        $admin = $this->as('admin');
        $at = 'resource=owners&action=create&at=header&owner=3&part=0';
        $dialog = $admin->get("/admin/api/act?{$at}")->assertStatus(200);
        // Whose it is, is neither asked nor taken.
        self::assertSame(['title', 'system', 'sha1', 'size'], array_keys($dialog->json('form.values')));
        self::assertSame('For ' . Player::findOrFail(3)->name . '.', $dialog->json('text'));
        parse_str($at, $place);
        $values = ['title' => 'New one', 'system' => 'gba', 'sha1' => sha1('new'), 'size' => '4096'];
        $more = ['owner' => $place['owner'], 'part' => $place['part']];
        $this->act($admin, 'owners.create', 'header', [], [...$values, 'player_id' => '1'], $more)->assertStatus(422);
        $this->act($admin, 'owners.create', 'header', [], $values, $more)->assertStatus(200)->assertJson(
            'message',
            'Game created',
        );
        $game = Game::query()->where('title', 'New one')->first();
        self::assertSame([3, 4096], [$game?->player_id, $game?->size]);
    }

    #[DataProvider('drivers')]
    public function testAQueuedActionGoesOnRowByRowAndIsToldToWhoBeganIt(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        $begun = $this->act($admin, 'games.find-boxart', 'bulk', ['1', '2', '3', '99999'])->assertStatus(200);
        self::assertSame('Find boxart has begun for 3 games.', $begun->json('message'));
        self::assertSame(['99999'], array_column($begun->json('failed'), 'key'));
        $run = $begun->json('run');
        self::assertSame(3, $this->rowsIn('jobs'));
        $told = $admin->get("/admin/api/runs/{$run}")->assertStatus(200);
        self::assertSame([3, 0, false], [$told->json('total'), $told->json('done'), $told->json('ended')]);
        // One was deleted while it waited.
        Game::findOrFail(2)->delete();
        $later = $this->app->container->get(RunLater::class);
        foreach ([0, 1, 2] as $place) {
            $later->handle($run, $place);
        }
        $told = $admin->get("/admin/api/runs/{$run}");
        self::assertSame([3, 3, 2, true], [
            $told->json('total'),
            $told->json('done'),
            $told->json('failures'),
            $told->json('ended'),
        ]);
        self::assertSame(
            ['2' => 'There is no game with this key any more.', '3' => 'No box is known for this game.'],
            array_column($told->json('failed'), 'message', 'key'),
        );
        self::assertNotNull(Game::findOrFail(1)->boxart);
        self::assertSame(404, $this->as('support')->get("/admin/api/runs/{$run}")->status);
        self::assertSame(401, $this->visitor()->get("/admin/api/runs/{$run}")->status);
        self::assertSame(404, $admin->get('/admin/api/runs/none')->status);
    }

    public function testAnActionOfAPageGoesOnInTheQueueToo(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $begun = $admin
            ->post('/admin/api/act', [
                'page' => 'growth',
                'action' => 'count-ahead',
                'at' => 'page',
                'keys' => [],
                'on' => ['window' => '7'],
                'once' => self::press(),
            ])
            ->assertStatus(200);
        self::assertSame('Count all periods has begun.', $begun->json('message'));
        $run = $begun->json('run');
        self::assertFalse($admin->get("/admin/api/runs/{$run}")->json('ended'));
        $this->app->container->get(RunLater::class)->handle($run, 0);
        $told = $admin->get("/admin/api/runs/{$run}");
        self::assertSame([1, 1, 0, true], [
            $told->json('total'),
            $told->json('done'),
            $told->json('failures'),
            $told->json('ended'),
        ]);
    }

    public function testAJobThatIsGivenTwiceIsDoneOnceAndOneCutShortSaysSo(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $run = $this->act($admin, 'games.find-boxart', 'bulk', ['1', '2'])->json('run');
        $later = $this->app->container->get(RunLater::class);
        $later->handle($run, 0);
        Game::findOrFail(1)->save(['boxart' => null]);
        $later->handle($run, 0);
        self::assertNull(Game::findOrFail(1)->boxart, 'It is not done again.');
        // The worker died with the second in hand, and the queue gives the job to another.
        $this->db
            ->table('deck_run_rows')
            ->where('run', $run)
            ->where('place', 1)
            ->update([
                'state' => 'running',
                'tries' => 3,
            ]);
        $later->handle($run, 1);
        $told = $admin->get("/admin/api/runs/{$run}");
        self::assertTrue($told->json('ended'));
        self::assertStringContainsString('cut short', $told->json('failed.0.message'));
        self::assertNull(Game::findOrFail(2)->boxart);
    }

    public function testWhatIsLateIsAskedAgainWhetherItMayBe(): void
    {
        $this->start();
        $run = $this->act($this->as('admin'), 'games.find-boxart', 'bulk', ['1'])->json('run');
        $this->db->table('deck_runs')->update(['person' => 'support']);
        $this->app->container->get(RunLater::class)->handle($run, 0);
        self::assertNull(Game::findOrFail(1)->boxart);
        $this->db->table('deck_run_rows')->update(['state' => 'waiting']);
        $this->db->table('deck_runs')->update(['person' => 'gone']);
        $this->app->container->get(RunLater::class)->handle($run, 0);
        self::assertNull(Game::findOrFail(1)->boxart);
    }

    public function testDeletingFromAPageLeadsToTheList(): void
    {
        $this->start();
        $admin = $this->as('admin');
        $ask = $admin->get('/admin/api/r/games/7')->json('actions');
        self::assertSame(['edit', 'delete'], array_column($ask, 'name'));
        self::assertSame('Delete this game?', $ask[1]['confirm']['title']);
        $done = $this->act($admin, 'games.delete', 'page', ['7'])->assertStatus(200);
        self::assertSame(['message' => 'Game deleted', 'to' => '/r/games'], $done->json());
        $admin->get('/admin/api/r/games/7')->assertStatus(404);
        $done = $this->act($admin, 'games.delete', 'bulk', ['8', '9'])->assertStatus(200);
        self::assertSame(['message' => 'Deleted 2 games.'], $done->json());
        $admin->delete('/admin/api/r/games/10')->assertStatus(200)->assertJson('to', '/r/games');
        self::assertNull(Game::find(10));
        // A player is never deleted, as the resource does not say so.
        $admin->delete('/admin/api/r/players/7')->assertStatus(404);
        $this->as('support')->delete('/admin/api/r/games/11')->assertStatus(404);
        $this->visitor()->delete('/admin/api/r/games/11')->assertStatus(401);
        self::assertNotNull(Game::find(11));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function player(int $id, array $values): void
    {
        $this->db->table('players')->where('id', $id)->update($values);
    }

    private function openTicket(): string
    {
        $ticket = Ticket::query()->orderBy('id')->first();
        self::assertInstanceOf(Ticket::class, $ticket);
        $ticket->save(['is_open' => true]);
        return (string) $ticket->id;
    }

    private function rowsIn(string $table): int
    {
        return $this->db->table($table)->count();
    }

    /**
     * What a person could change here, to see that nobody did.
     */
    private function everything(): string
    {
        $tables = ['players', 'games', 'tickets', 'replies', 'deck_runs', 'jobs'];
        return serialize(array_map(fn(string $table): array => $this->db->table($table)->get(), $tables));
    }

    /**
     * A panel of players whose page has the whole list of their games, with all that can be done in it.
     */
    private function owners(): void
    {
        $this->app->container->instance(Panel::class, Panel::describe(
            'Test',
            [Owners::class, Games::class, Saves::class, Players::class, Tickets::class],
            $this->app->container,
        ));
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        sort($names);
        return $names;
    }
}

final class Owners extends Resource
{
    public string $model = Player::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(Related::make('games', Games::class));
    }
}
