<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Contracts\Events\Dispatcher;
use Crab\Deck\Action\Action;
use Crab\Deck\Action\DeleteAction;
use Crab\Deck\Action\LinkAction;
use Crab\Deck\Changed;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Layout\Columns;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Report\Chart;
use Crab\Deck\Report\Stat;
use Crab\Deck\Report\Stats;
use Crab\Deck\Resource;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\ToggleFilter;
use Crab\Deck\Table\YesNoFilter;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\Everyone;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Testing\Api;
use Crab\Tide\ModelQuery;
use Crab\Validation\Data;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pages that are about no row: their filters, actions, numbers, charts and lists.
 */
final class ReportTest extends PanelTestCase
{
    public function testAPageSaysWhatIsOnItAndAsksForNothingThatLoadsLater(): void
    {
        Sales::$asked = [];
        $page = $this->sales()->get('/admin/api/p/sales?filter[window]=7')->assertStatus(200)->json();
        self::assertSame([], Sales::$asked, 'Numbers and charts wait until they are seen.');
        self::assertSame('Sales', $page['title']);
        self::assertSame('Counted each night.', $page['text']);
        self::assertSame(
            [
                [
                    'is' => 'select',
                    'name' => 'window',
                    'label' => 'Window',
                    'options' => [['value' => '7', 'label' => '7 days'], ['value' => '30', 'label' => '30 days']],
                    'kept' => true,
                    'default' => '30',
                    'value' => '7',
                ],
                ['is' => 'toggle', 'name' => 'pro', 'label' => 'Pro', 'value' => null],
            ],
            $page['filters'],
        );
        self::assertSame(
            ['is' => 'stats', 'id' => '0', 'title' => 'Money', 'wide' => true, 'anchor' => 'money', 'every' => 60],
            $page['blocks'][0],
        );
        self::assertSame(
            ['is' => 'chart', 'id' => '1', 'title' => 'Sold in 7 days', 'height' => 280],
            $page['blocks'][1],
        );
        self::assertSame(['refresh', 'log', 'off'], array_column($page['actions'], 'name'));
        self::assertTrue($page['actions'][2]['off']);
        $section = $page['blocks'][3];
        self::assertSame('What Ada sees', $section['text']);
        self::assertSame('https://example.com/7.csv', $section['actions'][0]['link']);
        self::assertSame(['text' => '22 Dec 2026, 12:00'], $section['in'][0]['value']);
        self::assertSame("{\n    \"a\": 1\n}", $section['in'][1]['value']['text']);
    }

    public function testNumbersAreWrittenAndComparedAndAskOnceForTheirReport(): void
    {
        Sales::$asked = [];
        $stats = $this
            ->sales()
            ->get('/admin/api/part?page=sales&id=0&on[window]=7&on[pro]=1')
            ->assertStatus(200)
            ->json();
        self::assertSame(['money 7 pro for ada'], Sales::$asked);
        self::assertSame('In 7 days', $stats['text']);
        self::assertSame(
            [
                [
                    'label' => 'Earned',
                    'value' => 'USD 1,204.50',
                    'text' => '+20.5% vs the week before',
                    'color' => 'green',
                    'mark' => 'arrow-up-02',
                    'trend' => [1, 2.5, 3],
                ],
                [
                    'label' => 'Lost',
                    'value' => '3',
                    'text' => '-25% vs before',
                    'color' => 'green',
                    'mark' => 'arrow-down-02',
                    'link' => '#money',
                ],
                ['label' => 'Refunds', 'value' => '—', 'text' => 'Nothing to compare with'],
                ['label' => 'Played', 'value' => '1 hour', 'text' => 'The same as before'],
                ['label' => 'Kept', 'value' => '1.4 MB'],
            ],
            $stats['stats'],
        );
    }

    public function testAChartHasItsOwnFilterBesideThePages(): void
    {
        $api = $this->sales();
        $chart = $api
            ->get('/admin/api/part?page=sales&id=1&on[window]=7&filter[level]=hard')
            ->assertStatus(200)
            ->json();
        self::assertSame(['7 hard'], $chart['labels']);
        self::assertSame('Sold in 7 days', $chart['title']);
        self::assertSame(['level'], array_column($chart['filters'], 'name'));
        self::assertSame('hard', $chart['filters'][0]['value']);
        self::assertSame(
            [
                ['name' => 'New', 'values' => [12.5], 'shown' => ['12.5%'], 'color' => 'green'],
                ['name' => 'Lost', 'values' => [null], 'shown' => [null]],
            ],
            $chart['series'],
        );
        self::assertSame(['bar', '%', 0, 100, true], [
            $chart['is'],
            $chart['unit'],
            $chart['min'],
            $chart['max'],
            $chart['stacked'],
        ]);
        // Emptied, one that is kept is what it was at first.
        self::assertSame(
            ['30 easy'],
            $api->get('/admin/api/part?page=sales&id=1&on[window]=&filter[level]=')->json('labels'),
        );
        foreach ([
            'on[level]=hard' => 422,
            'filter[window]=7' => 422,
            'filter[level]=none' => 422,
            'on[window]=1' => 422,
            'on=7' => 422,
            'filter[level][]=hard' => 422,
            'sort=x' => 422,
            'after=x' => 422,
        ] as $more => $status) {
            $api->get("/admin/api/part?page=sales&id=1&{$more}")->assertStatus($status);
        }
    }

    public function testASizeIsDrawnInTheUnitOfTheLargest(): void
    {
        $chart = $this->sales()->get('/admin/api/part?page=sales&id=2.0')->assertStatus(200)->json();
        self::assertSame('MB', $chart['unit']);
        self::assertSame([0.5, 2, null, 0], $chart['series'][0]['values']);
        self::assertSame(['512 KB', '2.0 MB', null, '0 B'], $chart['series'][0]['shown']);
        self::assertSame(['1', '2', '3', '4'], $chart['labels']);
        self::assertSame('Size', $chart['series'][0]['name']);
        $empty = $this->sales()->get('/admin/api/part?page=sales&id=2.1')->assertStatus(200)->json();
        self::assertSame([[], [], 'Nothing yet'], [$empty['labels'], $empty['series'], $empty['empty']]);
    }

    public function testAListOnAPageIsTheResourcesOwnNarrowedByThePagesFilters(): void
    {
        $api = $this->sales();
        $list = $api->get('/admin/api/part?page=sales&id=4&sort=title')->assertStatus(200)->json();
        self::assertSame(
            ['First <b>', 'Second'],
            array_column(array_column(array_column($list['rows'], 'cells'), 0), 'text'),
        );
        self::assertSame('Those on the shelf', $list['text']);
        self::assertSame(['create'], array_column($list['header'], 'name'));
        self::assertCount(1, $api->get('/admin/api/part?page=sales&id=4&on[pro]=1')->json('rows'));
        // Its own filter has the name of the page's, and neither is taken for the other.
        self::assertCount(0, $api->get('/admin/api/part?page=sales&id=4&filter[pro]=1')->json('rows'));
        self::assertCount(2, $api->get('/admin/api/part?page=sales&id=5')->json('rows'), 'Without query() it has all.');
        $made = $api->get('/admin/api/part?page=sales&id=6&on[window]=7')->json();
        self::assertSame(['Made', 'For 7 days'], [$made['title'], $made['text']]);
        self::assertSame('#money', $made['rows'][0]['cells'][0]['link']);
    }

    public function testActionsOfAPageAreDoneOnceAndTold(): void
    {
        Sales::$asked = [];
        $app = $this->app([BookShelf::class, Sales::class]);
        $told = [];
        $events = new \Crab\Events\Dispatcher($app->container);
        $app->container->instance(Dispatcher::class, $events);
        $events->listen(Changed::class, static function (Changed $changed) use (&$told): void {
            $told[] = "{$changed->person->id} {$changed->did} {$changed->resource} " . json_encode($changed->values);
        });
        $api = $this->api($app);
        $do = static fn(
            array $what,
            string $once = 'aaaaaaaaaaaaaaaa',
        ): \Crab\Testing\ApiResponse => $api->post('/admin/api/act', [
            'page' => 'sales',
            'at' => 'page',
            'keys' => [],
            'once' => $once,
            ...$what,
        ]);
        $do(['action' => 'refresh'])->assertStatus(200)->assertJson('message', 'Fresh');
        $do(['action' => 'refresh'])->assertStatus(200);
        self::assertSame(['refresh for ada'], Sales::$asked);
        $dialog = $api->get('/admin/api/act?page=sales&at=page&action=log&on[window]=7')->assertStatus(200)->json();
        self::assertSame(
            ['page' => 'sales', 'on' => ['window' => '7']],
            array_intersect_key($dialog['form'], [
                'page' => 1,
                'on' => 1,
                'resource' => 1,
                'key' => 1,
            ]),
        );
        $do(['action' => 'log', 'values' => ['note' => '']], 'aaaaaaaaaaaaaaab')->assertStatus(422);
        $do(['action' => 'log', 'values' => ['note' => 'x']], 'aaaaaaaaaaaaaaac')->assertJson('message', 'Noted x');
        self::assertSame(['ada refresh ' . Sales::class . ' []', 'ada log ' . Sales::class . ' {"note":"x"}'], $told);
        $do(['action' => 'off'], 'aaaaaaaaaaaaaaad')->assertStatus(409);
        $do(['action' => 'none'], 'aaaaaaaaaaaaaaae')->assertStatus(404);
        $do(['action' => 'refresh', 'keys' => ['1']], 'aaaaaaaaaaaaaaaf')->assertStatus(422);
        $do(['action' => 'refresh', 'at' => 'header'], 'aaaaaaaaaaaaaaag')->assertStatus(422);
        $do(['action' => 'refresh', 'resource' => 'book-shelf'], 'aaaaaaaaaaaaaaah')->assertStatus(422);
        $do(['action' => 'refresh', 'on' => ['window' => '1']], 'aaaaaaaaaaaaaaai')->assertStatus(422);
        // A row of a list on the page, which the page's filters keep out of reach.
        $delete = ['action' => 'delete', 'at' => 'row', 'part' => '4', 'keys' => ['1']];
        $do([...$delete, 'on' => ['pro' => '1']], 'aaaaaaaaaaaaaaaj')->assertStatus(404);
        $do($delete, 'aaaaaaaaaaaaaaak')->assertStatus(200)->assertJson('message', 'Book deleted');
        self::assertNull(Book::find(1));
    }

    public function testWhoMayNotIsAnsweredAsIfItWereNotThere(): void
    {
        $access = new Everyone(['eve see', 'eve refresh', 'bob refresh']);
        $app = $this->app([BookShelf::class, Sales::class], $access);
        foreach (['p/sales', 'part?page=sales&id=0', 'act?page=sales&at=page&action=log'] as $address) {
            $this->api($app, 'eve')->get("/admin/api/{$address}")->assertStatus(404);
        }
        $bob = $this->api($app, 'bob');
        self::assertSame(['log', 'off'], array_column($bob->get('/admin/api/p/sales')->json('actions'), 'name'));
        $bob->post('/admin/api/act', [
            'page' => 'sales',
            'action' => 'refresh',
            'at' => 'page',
            'keys' => [],
            'once' => 'aaaaaaaaaaaaaaaa',
        ])->assertStatus(404);
        // Shown to ada alone.
        $bob->get('/admin/api/part?page=sales&id=7')->assertStatus(404);
        $this->api($app)->get('/admin/api/part?page=sales&id=7')->assertStatus(200);
        $this->api($app)->get('/admin/api/part?page=sales&id=3')->assertStatus(404);
        $this->api($app)->get('/admin/api/part?page=book-shelf&id=3')->assertStatus(404);
    }

    public function testWhatIsOnARowsPageIsGivenTheRow(): void
    {
        $api = $this->api($this->app([BookShelf::class]));
        $page = $api->get('/admin/api/r/book-shelf/1')->assertStatus(200)->json();
        self::assertSame(['stats', 'chart', 'text'], array_column($page['blocks'], 'is'));
        self::assertSame('First <b>!', $page['blocks'][2]['value']['text']);
        self::assertSame(
            [['label' => 'Letters', 'value' => '9']],
            $api->get('/admin/api/part?resource=book-shelf&key=1&id=0')->json('stats'),
        );
        self::assertSame(
            ['a' => 1],
            array_combine(...array_values(array_intersect_key([
                ...($chart = $api->get('/admin/api/part?resource=book-shelf&key=1&id=1')->json()),
                'values' => $chart['series'][0]['values'],
            ], ['labels' => 1, 'values' => 1]))),
        );
        self::assertSame(
            [3],
            $api->get('/admin/api/part?resource=book-shelf&key=1&id=1&filter[times]=3')->json('series.0.values'),
        );
        $api->get('/admin/api/part?resource=book-shelf&key=1&id=1&on[window]=7')->assertStatus(422);
    }

    public function testWhatOnlyAClosureNamesComesWithItsDrawing(): void
    {
        $api = $this->sales();
        self::assertArrayHasKey('refresh', $api->get('/admin/api/panel')->json('icons'));
        $icons = $api->get('/admin/api/part?page=sales&id=7')->json('icons');
        self::assertSame(['rocket-01'], array_keys($icons));
        self::assertStringStartsWith('M', $icons['rocket-01']['line']);
    }

    public function testALinkToAPage(): void
    {
        self::assertSame('/p/sales', Sales::to());
        self::assertSame('/p/sales#money', Sales::to('money'));
        self::assertSame('/p/sales?filter%5Bwindow%5D=7#money', Sales::to('money', ['window' => '7']));
    }

    /**
     * @return iterable<string, array{\Closure(): list<mixed>, string, 2?: \Closure(): list<mixed>, 3?: \Closure(): list<mixed>}>
     */
    public static function mistakes(): iterable
    {
        $stats = static fn(): array => [];
        yield 'an input' => [static fn(): array => [TextInput::make('a')], 'TextInput "a" cannot stand here'];
        yield 'a value of nothing' => [static fn(): array => [Text::make('a')], 'give the value with state()'];
        yield 'a computed value' => [
            static fn(): array => [Computed::make('a', $stats)],
            'is computed for rows, and there are none here',
        ];
        yield 'a filter it has not' => [
            static fn(): array => [Stats::make('A', static fn(Data $filters, string $window): array => [])],
            'takes $window, a string, which cannot be given',
        ];
        yield 'the report where the page is drawn' => [
            static fn(): array => [
                Stats::make('A', $stats)
                    ->report($stats)
                    ->label(static fn(array $report): string => 'x'),
            ],
            'label() of Stats "A" takes $report',
        ];
        yield 'one anchor twice' => [
            static fn(): array => [
                Stats::make('A', $stats)->anchor('a'),
                Columns::make()->schema(Stats::make('B', $stats)->anchor('a')),
            ],
            'two parts of the page have the anchor "a"',
        ];
        yield 'an anchor of two words' => [static fn(): array => [Stats::make('A', $stats)->anchor('a b')], '"a b"'];
        yield 'too often' => [static fn(): array => [Stats::make('A', $stats)->every(1)], '5 is the least'];
        yield 'an axis that ends before it begins' => [
            static fn(): array => [Chart::line('A', $stats)->min(5)->max(1)],
            'goes from 5 to 1',
        ];
        yield 'a colour there is not' => [
            static fn(): array => [Chart::line('A', $stats)->colors(['x' => 'pink'])],
            '"pink" is not a colour',
        ];
        yield 'a chart of no name' => [static fn(): array => [Chart::line('', $stats)], 'has no title'];
        yield 'two units' => [static fn(): array => [Chart::line('A', $stats)->fileSize()->unit('x')], 'keep one'];
        yield 'a filter of a chart that is the page\'s' => [
            static fn(): array => [Chart::line('A', $stats)->filters(ToggleFilter::make('pro'))],
            'and the page both have a filter "pro"',
            static fn(): array => [ToggleFilter::make('pro')],
        ];
        yield 'a resource that is not in the panel' => [
            static fn(): array => [Related::make('x', Sales::class)],
            'which is not in the panel',
        ];
        yield 'a filter with a query' => [
            static fn(): array => [],
            'has query(), and there are no rows of its own here',
            static fn(): array => [ToggleFilter::make('a')->query(static fn(): null => null)],
        ];
        yield 'a filter that offers nothing' => [
            static fn(): array => [],
            'offers nothing; say what with options()',
            static fn(): array => [SelectFilter::make('a')],
        ];
        yield 'a filter by a relation' => [
            static fn(): array => [],
            'so it cannot be narrowed by one',
            static fn(): array => [SelectFilter::make('author.name')],
        ];
        yield 'two filters of one name' => [
            static fn(): array => [],
            'two filters are called "a"',
            static fn(): array => [YesNoFilter::make('a'), ToggleFilter::make('a')],
        ];
        yield 'an action about a row' => [
            static fn(): array => [],
            'is about rows, and there is none here',
            static fn(): array => [],
            static fn(): array => [DeleteAction::make()],
        ];
        yield 'an icon there is not' => [
            static fn(): array => [],
            'mark() of LinkAction "a": "home-99" is no icon',
            static fn(): array => [],
            static fn(): array => [LinkAction::make('a')->mark('home-99')->url('/')],
        ];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeStopsTheServerFromStarting(
        \Closure $content,
        string $message,
        ?\Closure $filters = null,
        ?\Closure $actions = null,
    ): void {
        [Any::$content, Any::$filters, Any::$actions] = [$content, $filters, $actions];
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([Any::class])));
    }

    public function testAMisspeltMethodOfAPageIsFound(): void
    {
        self::assertStringContainsString('did you mean filters()?', $this->refusal(fn(): App => $this->app([
            MisspeltPage::class,
        ])));
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function madeWrong(): iterable
    {
        yield 'no array' => [static fn(): string => 'x', 'gives a string'];
        yield 'text' => [static fn(): array => ['a' => 'x'], 'has a string among its values'];
        yield 'too few' => [
            static fn(): array => ['labels' => ['a', 'b'], 'series' => ['x' => [1]]],
            '"x" has 1 values, and there are 2 labels',
        ];
        yield 'no number' => [static fn(): array => ['a' => NAN], 'is no number'];
        yield 'no list' => [static fn(): array => ['labels' => ['a'], 'series' => ['x' => 1]], 'is no list of values'];
    }

    #[DataProvider('madeWrong')]
    public function testAChartSaysWhatIsWrongWithWhatItWasGiven(\Closure $values, string $message): void
    {
        $sent = $values;
        Any::$content = static fn(): array => [Chart::line('A', $sent)];
        Any::$filters = Any::$actions = null;
        $log = tempnam(sys_get_temp_dir(), 'deck');
        $this->api($this->app([Any::class], config: ['log' => ['path' => $log]]))->get(
            '/admin/api/part?page=any&id=0',
        )->assertStatus(500);
        self::assertStringContainsString($message, (string) file_get_contents((string) $log));
        unlink((string) $log);
    }

    private function sales(): Api
    {
        return $this->api($this->app([BookShelf::class, Sales::class]));
    }
}

final class Sales extends Page
{
    /**
     * @var list<string> What was asked of the closures, for the tests.
     */
    public static array $asked = [];
    public string $text = 'Counted each night.';

    public function filters(): array
    {
        return [
            SelectFilter::make('window')->options(['7' => '7 days', '30' => '30 days'])->default('30'),
            ToggleFilter::make('pro'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('refresh')
                ->mark('refresh')
                ->run(static function (Person $person): void {
                    Sales::$asked[] = "refresh for {$person->id}";
                })
                ->done('Fresh'),
            Action::make('log')->schema(TextInput::make('note')->required())->run(
                static fn(Data $data): string => "Noted {$data->note}",
            ),
            Action::make('off')->enabled(false)->run(static fn(): null => null),
            LinkAction::make('nowhere')->url(static fn(): ?string => null),
        ];
    }

    public function content(): array
    {
        return [
            Stats::make('Money', static fn(array $report): array => [
                Stat::make('Earned', $report['earned'])
                    ->unit('USD')
                    ->against(1_000, 'the week before')
                    ->trend([1, 2.5, 3]),
                Stat::make('Lost', 3)->against(4)->color('green')->link('#money'),
                Stat::make('Refunds', null)->against(0)->trend([1]),
                Stat::make('Played', 1)->unit('hours', 'hour')->against(1),
                Stat::make('Kept', 1_468_006)->fileSize(),
            ])
                ->text(static fn(array $report): string => $report['text'])
                ->report(static function (Data $filters, Person $person): array {
                    Sales::$asked[] =
                        "money {$filters->window} " . ($filters->pro ? 'pro' : 'all') . " for {$person->id}";
                    return ['earned' => 1_204.5, 'text' => "In {$filters->window} days"];
                })
                ->wide()
                ->anchor('money')
                ->every(60),
            Chart::bar('Sold', static fn(Data $filters): array => [
                'labels' => ["{$filters->window} {$filters->level}"],
                'series' => ['New' => ['12.5'], 'Lost' => [null]],
            ])
                ->label(static fn(Data $filters): string => "Sold in {$filters->window} days")
                ->filters(SelectFilter::make('level')->options(['easy', 'hard'])->default('easy'))
                ->unit('%')
                ->min(0)
                ->max(100)
                ->stacked()
                ->colors(['New' => 'green'])
                ->height(280),
            Columns::make(2)->schema(
                Chart::line('Size', static fn(): array => [
                    1 => 524_288,
                    2 => '2097152',
                    3 => null,
                    4 => 0,
                ])->fileSize(),
                Chart::line('None', static fn(): array => [])->empty('Nothing yet'),
            ),
            Section::make('Details')
                ->text(static fn(Person $person): string => "What {$person->name} sees")
                ->actions(LinkAction::make('export')->url(
                    static fn(Data $filters): string => "https://example.com/{$filters->window}.csv",
                ))
                ->schema(
                    Text::make('at')->state(new \DateTimeImmutable('2026-12-22 12:00')),
                    Code::make('raw')->state(['a' => 1]),
                ),
            Related::make('books', BookShelf::class)
                ->text('Those on the shelf')
                ->query(static fn(ModelQuery $books, Data $filters): ModelQuery => $filters->pro
                    ? $books->where('id', 2)
                    : $books),
            Related::make('all', BookShelf::class),
            Table::make('Made')
                ->text(static fn(Data $filters): string => "For {$filters->window} days")
                ->rows(static fn(): array => [['a' => 'x']])
                ->columns(Text::make('a')->link('#money')),
            Stats::make('Hers', static fn(): array => [
                Stat::make('a', 'b')->mark('rocket-01'),
                Stat::make('c', 1)->mark('arrow-up-02'),
            ])->visible(static fn(Person $person): bool => $person->id === 'ada'),
            Note::make('The end.'),
        ];
    }
}

final class BookShelf extends Resource
{
    public string $model = Book::class;
    public array $can = ['create', 'delete'];

    public function table(Table $table): Table
    {
        return $table
            ->columns(Text::make('title')->sortable())
            ->filters(ToggleFilter::make('pro')->query(
                static fn(ModelQuery $books): ModelQuery => $books->where('id', 0),
            ))
            ->actions(DeleteAction::make());
    }

    public function infolist(\Crab\Deck\Infolist\Infolist $infolist): \Crab\Deck\Infolist\Infolist
    {
        return $infolist->schema(
            Stats::make('Words', static fn(Book $book): array => ['Letters' => strlen($book->title)]),
            Chart::bar('Lines', static fn(Book $book, Data $filters): array => [
                'a' => $book->id * (int) $filters->times,
            ])->filters(SelectFilter::make('times')->options(['1', '3'])->default('1')),
            Text::make('loud')->state(static fn(Book $book): string => "{$book->title}!"),
        );
    }
}

final class Any extends Page
{
    public static ?\Closure $content = null;
    public static ?\Closure $filters = null;
    public static ?\Closure $actions = null;

    public function filters(): array
    {
        return self::$filters === null ? [] : (self::$filters)();
    }

    public function actions(): array
    {
        return self::$actions === null ? [] : (self::$actions)();
    }

    public function content(): array
    {
        return self::$content === null ? [] : (self::$content)();
    }
}

final class MisspeltPage extends Page
{
    public function filter(): array
    {
        return [];
    }

    public function content(): array
    {
        return [];
    }
}
