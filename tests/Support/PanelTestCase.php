<?php

declare(strict_types=1);

namespace Crab\Deck\Tests\Support;

use Crab\App;
use Crab\Cache\CachePlugin;
use Crab\Config\Config;
use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Http\Request;
use Crab\Database\DatabasePlugin;
use Crab\Deck\Access;
use Crab\Deck\Block;
use Crab\Deck\DeckPlugin;
use Crab\Deck\File\Files;
use Crab\Deck\Form\Form;
use Crab\Deck\Given;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Session\SignedIn;
use Crab\Storage\StoragePlugin;
use Crab\Testing\Api;
use Crab\Testing\FrozenClock;
use Crab\Tide\Description;
use Crab\Tide\TidePlugin;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Models.php';

abstract class PanelTestCase extends TestCase
{
    protected const string NOW = '2026-12-22 12:00:00';

    /**
     * An application with these in its panel, a database in memory with two
     * authors and two books, and a sign-in that believes the header X-Person.
     *
     * @param list<class-string<Resource|Page>> $show
     * @param array<string, mixed> $config
     */
    protected function app(array $show, ?Access $access = new Everyone(), array $config = []): App
    {
        $app = new App(new Config([
            'app' => ['name' => 'Test', 'debug' => false],
            'database' => ['connections' => ['main' => ['dsn' => 'sqlite::memory:']]],
            'log' => ['path' => 'php://memory'],
            'cache' => ['store' => 'array'],
            'storage' => ['default' => 'memory', 'disks' => ['memory' => ['driver' => 'memory']]],
            ...$config,
        ]));
        $app->container->instance(Clock::class, new FrozenClock(self::NOW));
        $app->register(
            new CachePlugin(),
            new DatabasePlugin(),
            new StoragePlugin(),
            new TidePlugin(),
            new DeckPlugin($show),
        );
        if ($access !== null) {
            $app->container->instance(Access::class, $access);
            $app->container->instance(SignedIn::class, new ByHeader());
        }
        $app->define();
        $db = $app->container->get(Database::class);
        $db->execute('create table authors (id integer primary key, name text not null, secret text not null)');
        $db->execute(
            'create table books (id integer primary key, author_id integer, title text not null, note text, level text not null, mood integer not null, in_print integer not null, size integer not null, price real not null, cover text, meta text not null, token text not null, sold_at text)',
        );
        $db->execute(
            'create table deck_files (id integer primary key, token text not null, person text not null, used_for text not null, name text not null, type text not null, size integer not null, ends_at integer not null)',
        );
        $db->execute(
            'create table deck_places (id integer primary key, disk text, path text not null, is_left integer not null default 0, ends_at integer not null)',
        );
        $db->table('authors')->insertMany([
            ['id' => 1, 'name' => 'Ada', 'secret' => 'ada-secret'],
            ['id' => 2, 'name' => 'Grace', 'secret' => 'grace-secret'],
        ]);
        $book = [
            'level' => 'hard',
            'mood' => 0,
            'in_print' => 1,
            'size' => 1_468_006,
            'price' => 12.5,
            'cover' => 'https://example.com/a.png',
            'meta' => '{"pages":320,"tags":["php","é"]}',
            'token' => 'book-token',
            'sold_at' => '2026-12-22 09:00:00',
        ];
        $db->table('books')->insertMany([
            ['id' => 1, 'author_id' => 1, 'title' => 'First <b>', 'note' => 'A long note about it', ...$book],
            ['id' => 2, 'author_id' => null, 'title' => 'Second', 'note' => null, ...$book, 'sold_at' => null],
        ]);
        return $app;
    }

    protected function api(App $app, string $person = 'ada'): Api
    {
        return new Api($app, ['X-Person' => $person, 'Sec-Fetch-Site' => 'same-origin']);
    }

    /**
     * @param class-string $model
     */
    protected function place(string $in, ?string $model = Book::class): Place
    {
        $app = $this->app([]);
        $description = $model === null ? null : Description::of($model);
        return new Place(
            'Books',
            $in,
            $in === 'form' ? Form::FAMILIES : Infolist::FAMILIES,
            $in === 'form' || $model === null ? [Person::class] : [$model, Person::class],
            $in === 'form',
            $description,
            $app->container,
            new \ArrayObject(),
        );
    }

    /**
     * What a block that shows a value makes of the first book.
     *
     * @return array<string, mixed>
     */
    protected function drawn(Block $block, int $book = 1): array
    {
        $infolist = new Infolist()
            ->schema($block)
            ->prepare($this->place('infolist'));
        $row = $infolist->read(Book::query(), $book);
        self::assertInstanceOf(Book::class, $row);
        return $infolist->draw($row, Given::to(new Person('1', 'Ada'), new Everyone()))[0] ?? [];
    }

    protected function given(string $person): Given
    {
        return Given::to(new Person($person, ucfirst($person)), new Everyone());
    }

    protected function files(): Files
    {
        return $this->app([])->container->get(Files::class);
    }

    protected function refusal(\Closure $do): string
    {
        try {
            $do();
        } catch (\LogicException $error) {
            return $error->getMessage();
        }
        self::fail('Nothing was refused.');
    }
}

final class Everyone implements Access
{
    /**
     * @param list<string> $not What nobody may: "create", or "ada see 3" for a row that one person may not see.
     */
    public function __construct(
        private readonly array $not = [],
    ) {}

    public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
    {
        return null;
    }

    public function person(string $id): Person
    {
        return new Person($id, ucfirst($id));
    }

    public function rows(Person $person, Resource $resource, \Crab\Tide\ModelQuery $rows): void
    {
        foreach ($resource->model === Book::class ? $this->not : [] as $not) {
            if (preg_match("/^{$person->id} see (\\d+)$/D", $not, $match) !== 1) {
                continue;
            }

            $rows->where('id', '<>', (int) $match[1]);
        }
    }

    public function may(Person $person, string $do, Resource|Page $on, ?\Crab\Tide\Model $row): bool
    {
        $about = $row instanceof Book ? " {$row->id}" : '';
        return !in_array($do, $this->not, true) && !in_array("{$person->id} {$do}{$about}", $this->not, true);
    }
}

final class ByHeader implements SignedIn
{
    public function person(Request $request): ?Person
    {
        $name = $request->getHeaderLine('X-Person');
        return $name === '' ? null : new Person($name, ucfirst($name));
    }
}
