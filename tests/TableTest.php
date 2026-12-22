<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\ToggleFilter;
use Crab\Deck\Table\YesNoFilter;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\Everyone;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Deck\Tests\Support\Pause;
use Crab\Testing\WorkerHarness;
use Crab\Tide\ModelQuery;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/Support/Panels.php';

final class TableTest extends PanelTestCase
{
    protected function tearDown(): void
    {
        Shelves::$table = null;
        Shelves::$infolist = null;
        Shelves::$query = null;
    }

    /**
     * @return iterable<string, array{\Closure(Table): Table, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'an unknown column' => [
            static fn(Table $table): Table => $table->columns(Text::make('titel')),
            'Shelves, table: Text "titel": ' . Book::class . ' has no "titel" to show',
        ];
        yield 'a hidden column' => [
            static fn(Table $table): Table => $table->columns(Text::make('token')),
            'is #[Hidden], and is never shown',
        ];
        yield 'two of one name' => [
            static fn(Table $table): Table => $table->columns(Text::make('title'), Text::make('title')),
            'two columns are called "title"',
        ];
        yield 'a head that asks for a row' => [
            static fn(Table $table): Table => $table->columns(Text::make(
                'title',
            )->label(static fn(Book $book): string => $book->title)),
            'label() of Text "title" takes $book',
        ];
        yield 'big in a table' => [
            static fn(Table $table): Table => $table->columns(Text::make('title')->big()),
            'is big(), which is for the value a page is about',
        ];
        yield 'sorting by a list' => [
            static fn(Table $table): Table => $table->columns(Text::make('meta')->sortable()),
            'Text "meta" is sortable(), and rows cannot be put in its order',
        ];
        yield 'sorting by what is computed' => [
            static fn(Table $table): Table => $table->columns(
                Computed::make('pages', static fn(array $rows): array => [])->sortable(),
            ),
            'say how to sort by it with sortBy()',
        ];
        yield 'searching a date' => [
            static fn(Table $table): Table => $table->columns(Text::make('sold_at')->searchable()),
            'holds no text or number of this database to look in',
        ];
        yield 'searching what is computed' => [
            static fn(Table $table): Table => $table->columns(
                Computed::make('pages', static fn(array $rows): array => [])->searchable(),
            ),
            'no column holds it',
        ];
        yield 'a computed value of nothing' => [
            static fn(Table $table): Table => $table->columns(Computed::make('pages')),
            'says nothing of how it is computed',
        ];
        yield 'a computed value that asks for one row' => [
            static fn(Table $table): Table => $table->columns(Computed::make('pages', static fn(Book $book): array => [])),
            'the closure of Computed "pages" takes $book',
        ];
        yield 'a misspelt argument of a search' => [
            static fn(Table $table): Table => $table->columns(Text::make('id')->searchable(
                static fn(ModelQuery $books, string $serach): ModelQuery => $books,
            )),
            'searchable() of Text "id" takes $serach',
        ];
        yield 'an unknown filter' => [
            static fn(Table $table): Table => $table->filters(SelectFilter::make('genre')),
            'SelectFilter "genre": ' . Book::class . ' has no "genre" to narrow by',
        ];
        yield 'a filter by what is hidden' => [
            static fn(Table $table): Table => $table->filters(SelectFilter::make('token')->options(['a'])),
            'is #[Hidden], and people would learn what it holds',
        ];
        yield 'a filter by a relation\'s hidden column' => [
            static fn(Table $table): Table => $table->filters(SelectFilter::make('author.secret')),
            'has no "secret" to be chosen by',
        ];
        yield 'a filter that offers nothing' => [
            static fn(Table $table): Table => $table->filters(SelectFilter::make('title')),
            'offers nothing; say what with options()',
        ];
        yield 'a default that is not offered' => [
            static fn(Table $table): Table => $table->filters(SelectFilter::make('level')->default('hrad')),
            'has the default "hrad", which it does not offer',
        ];
        yield 'a yes or no that is never no' => [
            static fn(Table $table): Table => $table->filters(YesNoFilter::make('title')),
            'always has a value, so it is never no',
        ];
        yield 'a switch of nothing' => [
            static fn(Table $table): Table => $table->filters(ToggleFilter::make('no_cover')),
            'has no "no_cover" to narrow by',
        ];
        yield 'two filters of one name' => [
            static fn(Table $table): Table => $table->filters(
                YesNoFilter::make('in_print'),
                ToggleFilter::make('in_print'),
            ),
            'two filters are called "in_print"',
        ];
        yield 'an order by nothing' => [
            static fn(Table $table): Table => $table->defaultSort('titel'),
            'defaultSort() names "titel"',
        ];
        yield 'an order by what is hidden' => [
            static fn(Table $table): Table => $table->defaultSort('token'),
            'defaultSort() names "token"',
        ];
        yield 'an order in no direction' => [
            static fn(Table $table): Table => $table->defaultSort('title', 'down'),
            'takes "asc" or "desc", not "down"',
        ];
        yield 'too many on a page' => [
            static fn(Table $table): Table => $table->perPage(1_000),
            'is not from 1 to 200',
        ];
        yield 'rows of PHP in a resource' => [
            static fn(Table $table): Table => $table->rows(static fn(): array => []),
            'the table of a resource has rows()',
        ];
    }

    /**
     * @param \Closure(Table): Table $table
     */
    #[DataProvider('mistakes')]
    public function testAMistakeInATableStopsTheServerFromStarting(\Closure $table, string $message): void
    {
        Shelves::$table = $table;
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([Shelves::class])));
    }

    /**
     * @return iterable<string, array{\Closure(): list<\Crab\Deck\Block>, string}>
     */
    public static function partMistakes(): iterable
    {
        yield 'a table without rows' => [
            static fn(): array => [Table::make('Pages')->columns(Text::make('n'))],
            'Table "Pages" has no rows',
        ];
        yield 'a table without a title' => [
            static fn(): array => [Table::make()->rows(static fn(): array => [])],
            'a Table has no title',
        ];
        yield 'a table without columns' => [
            static fn(): array => [Table::make('Pages')->rows(static fn(): array => [])],
            'the table has no columns',
        ];
        yield 'sorting what PHP made' => [
            static fn(): array => [
                Table::make('Pages')
                    ->rows(static fn(): array => [])
                    ->columns(Text::make('n')->sortable()),
            ],
            'infolist, Table "Pages": Text "n" is sortable(), and the rows are made by rows()',
        ];
        yield 'filtering what PHP made' => [
            static fn(): array => [
                Table::make('Pages')
                    ->rows(static fn(): array => [])
                    ->columns(Text::make('n'))
                    ->filters(YesNoFilter::make('n')),
            ],
            'has filters, and its rows are made by rows()',
        ];
        yield 'a column\'s option outside a table' => [
            static fn(): array => [Section::make()->schema(Text::make('title')->sortable())],
            'infolist: Text "title" is sortable(), which is for a column of a table',
        ];
        yield 'a related list of a resource that is not there' => [
            static fn(): array => [Related::make('books', Lone::class)],
            'which is not in the panel',
        ];
        yield 'a related list of no relation' => [
            static fn(): array => [Related::make('sequels', Shelves::class)],
            'has no relation "sequels"; name one, or say which rows with query()',
        ];
        yield 'a related list of one' => [
            static fn(): array => [Related::make('author', Writers::class)],
            'is not a list of ' . Author::class,
        ];
    }

    /**
     * @param \Closure(): list<\Crab\Deck\Block> $blocks
     */
    #[DataProvider('partMistakes')]
    public function testAMistakeInAPartOfAPageDoesToo(\Closure $blocks, string $message): void
    {
        Shelves::$infolist = static fn(Infolist $infolist): Infolist => $infolist->schema(...$blocks());
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([
            Shelves::class,
            Writers::class,
        ])));
    }

    public function testAnOrInOneConditionLetsNoOtherBePassedBy(): void
    {
        // Either book is of the first author or unowned; only with the "or" kept in its place is a list right.
        Shelves::$query = static fn(ModelQuery $books): ModelQuery => $books
            ->where('author_id', 1)
            ->orWhereNull('author_id');
        Shelves::$table = static fn(Table $table): Table => $table
            ->columns(Text::make('title')->searchable())
            ->filters(ToggleFilter::make('odd')->query(
                static fn(ModelQuery $books): ModelQuery => $books->where('id', 1)->orWhere('id', 3),
            ));
        $app = $this->app([Shelves::class, Writers::class]);
        $db = $app->container->get(\Crab\Contracts\Database\Database::class);
        $db->execute(
            'insert into books select 3, 2, \'Third\', note, level, mood, in_print, size, price, cover, meta, token, sold_at from books where id = 1',
        );
        $api = $this->api($app);
        $keys = static fn(string $address): array => array_column(
            $api->get("/admin/api/{$address}")->assertStatus(200)->json('rows'),
            'key',
        );
        self::assertSame(['2', '1'], $keys('r/shelves'));
        self::assertSame(['1'], $keys('r/shelves?filter[odd]=1'));
        self::assertSame(['1'], $keys('r/shelves?q=first'));
        self::assertSame([], $keys('r/shelves?q=third'));
        // A row that query() leaves out is not there by its key either.
        self::assertSame(404, $api->get('/admin/api/r/shelves/3')->status);
        self::assertSame(200, $api->get('/admin/api/r/shelves/2')->status);
        // Of the first author only their own, though the "or" would let the unowned in; of the second none within reach.
        self::assertSame(['1'], $keys('part?resource=writers&key=1&id=0'));
        self::assertSame([], $keys('part?resource=writers&key=2&id=0'));
    }

    public function testAnOrderInQueryIsRefusedAsPagesWouldLoseRows(): void
    {
        foreach ([
            static fn(ModelQuery $books): ModelQuery => $books->orderBy('title'),
            static fn(ModelQuery $books): ModelQuery => $books->where('id', 1)->limit(5),
            static fn(ModelQuery $books): ModelQuery => Book::query(),
        ] as $query) {
            Shelves::$query = $query;
            $app = $this->app([Shelves::class], config: ['app' => ['name' => 'Test', 'debug' => true]]);
            $answer = $this->api($app)->get('/admin/api/r/shelves')->assertStatus(500);
            self::assertStringContainsString('query() of Shelves', (string) $answer->json('error.message'));
        }
    }

    public function testComputedValuesAreAskedOncePerPageByKeyOrInOrder(): void
    {
        $asked = new \ArrayObject();
        Shelves::$table = static fn(Table $table): Table => $table->columns(
            Computed::make('by_key', static function (array $rows, Person $person) use ($asked): array {
                $asked[] = count($rows);
                return [2 => "second for {$person->name}"];
            })->placeholder('None'),
            Computed::make('in_order', static fn(array $rows): array => array_map(
                static fn(Book $book): int => $book->id * 1_000,
                $rows,
            )),
            Computed::make('since', static fn(array $rows): array => [
                1 => new \DateTimeImmutable('2026-12-22 09:00:00'),
            ])->since(),
        );
        $app = $this->app([Shelves::class]);
        $list = $this->api($app)->get('/admin/api/r/shelves')->assertStatus(200);
        self::assertSame([2], (array) $asked);
        self::assertSame(
            [
                [['text' => 'second for Ada'], ['text' => '2,000'], null],
                [
                    ['text' => 'None', 'color' => 'gray'],
                    ['text' => '1,000'],
                    ['text' => '3 hours ago', 'tip' => '22 Dec 2026, 09:00'],
                ],
            ],
            array_column($list->json('rows'), 'cells'),
        );
        self::assertSame(
            [false, true, false],
            array_map(static fn(array $column): bool => isset($column['end']), $list->json('columns')),
        );
    }

    public function testRowsOfPhpAreArraysOrObjectsAndWhatAModelHidesStaysHidden(): void
    {
        Shelves::$infolist = static fn(Infolist $infolist): Infolist => $infolist->schema(
            Table::make('Pages')
                ->rows(static fn(Book $book, Person $person): array => [
                    [
                        'n' => 12_345,
                        'book_id' => 12_345,
                        'who' => $person->name,
                        'read' => true,
                        'in' => ['part' => $book->title],
                    ],
                    (object) ['n' => 2, 'book_id' => null, 'who' => null, 'read' => false, 'in' => null],
                ])
                ->columns(
                    Text::make('n'),
                    Text::make('book_id'),
                    Text::make('who')->format(static fn(string $value, array|object $row): string => "{$value}!"),
                    Icon::make('read')->yesNo(),
                    Text::make('in.part'),
                    Computed::make('twice', static fn(array $rows): array => [2, 4]),
                )
                ->rowLink(static fn(array|object $row): ?string => is_array($row)
                    ? '/r/shelves/1'
                    : 'javascript:alert(1)'),
            Table::make('Models')
                ->rows(static fn(): array => [Author::query()->find(1)])
                ->columns(Text::make('secret')),
        );
        $app = $this->app([Shelves::class], config: ['app' => ['name' => 'Test', 'debug' => true]]);
        $api = $this->api($app);
        $table = $api->get('/admin/api/part?resource=shelves&key=1&id=0')->assertStatus(200);
        self::assertSame(
            [
                [
                    'key' => '0',
                    'to' => '/r/shelves/1',
                    'cells' => [
                        ['text' => '12,345'],
                        ['text' => '12_345'],
                        ['text' => 'Ada!'],
                        ['text' => 'Yes', 'icon' => 'tick-02', 'color' => 'green'],
                        ['text' => 'First <b>'],
                        ['text' => '2'],
                    ],
                    'can' => [],
                ],
                [
                    'key' => '1',
                    'cells' => [
                        ['text' => '2'],
                        null,
                        null,
                        ['text' => 'No', 'icon' => 'cancel-01'],
                        null,
                        ['text' => '4'],
                    ],
                    'can' => [],
                ],
            ],
            $table->json('rows'),
        );
        $hidden = $api->get('/admin/api/part?resource=shelves&key=1&id=1')->assertStatus(500);
        self::assertStringNotContainsString('ada-secret', $hidden->body());
        self::assertStringContainsString('is #[Hidden], and is never shown', (string) $hidden->json('error.message'));
    }

    public function testARowOnesMayNotSeeIsNotInTheList(): void
    {
        $app = $this->app([Shelves::class], new Everyone(['ada see 2']));
        self::assertSame(['1'], array_column($this->api($app)->get('/admin/api/r/shelves')->json('rows'), 'key'));
        self::assertCount(2, $this->api($app, 'grace')->get('/admin/api/r/shelves')->json('rows'));
    }

    public function testWhatIsOnlyForSomeIsNoColumnSortOrFilterForOthers(): void
    {
        $forGrace = static fn(Person $person): bool => $person->id === 'grace';
        Shelves::$table = static fn(Table $table): Table => $table
            ->columns(
                Text::make('title'),
                Text::make('size')->sortable()->searchable()->visible($forGrace),
                Text::make('note')
                    ->visible(static fn(Book $book): bool => $book->id === 2)
                    ->placeholder('Empty'),
            )
            ->filters(YesNoFilter::make('in_print')->visible($forGrace));
        $app = $this->app([Shelves::class]);
        $ada = $this->api($app);
        $grace = $this->api($app, 'grace');
        $list = $ada->get('/admin/api/r/shelves');
        self::assertSame(['title', 'note'], array_column($list->json('columns'), 'name'));
        self::assertSame([], $list->json('filters'));
        self::assertSame(
            [['text' => 'Empty', 'color' => 'gray'], null],
            array_column(array_column($list->json('rows'), 'cells'), 1),
        );
        self::assertSame(
            ['title', 'size', 'note'],
            array_column($grace->get('/admin/api/r/shelves')->json('columns'), 'name'),
        );
        foreach (['sort=size', 'q=1468', 'filter[in_print]=yes'] as $query) {
            self::assertSame(422, $ada->get("/admin/api/r/shelves?{$query}")->status, $query);
            self::assertSame(200, $grace->get("/admin/api/r/shelves?{$query}")->status, $query);
        }
    }

    public function testAFilterOffersWhatTheRowsBelongTo(): void
    {
        Shelves::$table = static fn(Table $table): Table => $table
            ->columns(Text::make('title'))
            ->filters(SelectFilter::make('author.name')->label('Author'));
        $api = $this->api($this->app([Shelves::class]));
        $list = $api->get('/admin/api/r/shelves?filter[author.name]=1')->assertStatus(200);
        self::assertSame(['1'], array_column($list->json('rows'), 'key'));
        self::assertSame(
            [['value' => '1', 'label' => 'Ada'], ['value' => '2', 'label' => 'Grace']],
            $list->json('filters.0.options'),
        );
        self::assertSame('1', $list->json('filters.0.value'));
        $api->get('/admin/api/r/shelves?filter[author.name]=3')->assertStatus(422);
        $api->get('/admin/api/r/shelves?filter[author.name]=Ada')->assertStatus(422);
    }

    /**
     * One worker and one description: each list waits in the middle of the other.
     */
    public function testTwoPeopleAtOnceEachHaveTheirOwnList(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'deck');
        Shelves::$query = static function (ModelQuery $books, Person $person, Pause $pause): ModelQuery {
            $pause->here($person->id);
            return $books->where('id', $person->id === 'ada' ? 1 : 2);
        };
        Shelves::$table = static fn(Table $table): Table => $table->columns(
            Text::make('title')->format(static function (string $value, Person $person, Pause $pause): string {
                $pause->here($person->id);
                return "{$value} for {$person->name}";
            }),
            Computed::make('who', static function (array $rows, Person $person, Pause $pause): array {
                $pause->here($person->id);
                return array_map(static fn(Book $book): string => "{$person->name} {$book->id}", $rows);
            }),
        );
        $app = $this->app([Shelves::class], config: [
            'database' => ['connections' => ['main' => ['dsn' => "sqlite:{$file}"]]],
        ]);
        $ask = fn(string $person): array => $this
            ->api($app, $person)
            ->get('/admin/api/r/shelves')
            ->assertStatus(200)
            ->json('rows');
        [$ada, $grace] = WorkerHarness::run([], static function ($worker) use ($ask): array {
            $grace = $worker->spawn(static fn(): array => $ask('grace'));
            return [$ask('ada'), $grace->await()];
        });
        unlink($file);
        $log = $app->container->get(Pause::class)->log;
        self::assertSame(['ada waits', 'grace waits'], array_slice($log, 0, 2));
        self::assertSame([['text' => 'First <b> for Ada'], ['text' => 'Ada 1']], $ada[0]['cells']);
        self::assertSame([['text' => 'Second for Grace'], ['text' => 'Grace 2']], $grace[0]['cells']);
        self::assertCount(1, $ada);
        self::assertCount(1, $grace);
    }
}

/**
 * Books, listed and shown as each test says.
 */
final class Shelves extends Resource
{
    public static ?\Closure $table = null;
    public static ?\Closure $infolist = null;
    public static ?\Closure $query = null;

    public string $model = Book::class;

    public function query(ModelQuery $books, Person $person, Pause $pause): ModelQuery
    {
        return match (true) {
            self::$query === null => $books,
            new \ReflectionFunction(self::$query)->getNumberOfParameters() === 3 => (self::$query)(
                $books,
                $person,
                $pause,
            ),
            default => (self::$query)($books),
        };
    }

    public function table(Table $table): Table
    {
        return self::$table === null ? $table : (self::$table)($table);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return self::$infolist === null ? $infolist : (self::$infolist)($infolist);
    }
}

final class Writers extends Resource
{
    public string $model = Author::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(Related::make('books', Shelves::class));
    }
}

final class Lone extends Resource
{
    public string $model = Book::class;
}
