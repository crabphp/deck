<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Deck\Action\Action;
use Crab\Deck\Action\CreateAction;
use Crab\Deck\Action\DeleteAction;
use Crab\Deck\Action\Done;
use Crab\Deck\Action\EditAction;
use Crab\Deck\Action\LinkAction;
use Crab\Deck\Action\ViewAction;
use Crab\Deck\File\File;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\DatePicker;
use Crab\Deck\Input\MarkdownEditor;
use Crab\Deck\Input\Radio;
use Crab\Deck\Input\Repeater;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Upload;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Deck\Tests\Support\Pause;
use Crab\Http\Factory;
use Crab\Http\UploadedFile;
use Crab\Testing\Api;
use Crab\Testing\ApiResponse;
use Crab\Testing\WorkerHarness;
use Crab\Validation\Data;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/Support/Models.php';
require_once __DIR__ . '/Support/Panels.php';

/**
 * What a developer writes of actions and forms: what it comes to, and what is refused before anything serves.
 */
final class DescribedTest extends PanelTestCase
{
    protected function setUp(): void
    {
        Library::$table = Library::$infolist = Library::$form = null;
        Library::$abilities = ['create', 'edit', 'delete'];
        Shelvers::$infolist = null;
    }

    /**
     * @return iterable<string, array{\Closure(): list<mixed>, string}>
     */
    public static function mistakes(): iterable
    {
        $run = static fn(): null => null;
        $row = static fn(array $acts): \Closure => static fn(): array => [
            'table',
            static fn(Table $t): Table => $t->actions(...$acts),
        ];
        $bulk = static fn(array $acts): \Closure => static fn(): array => [
            'table',
            static fn(Table $t): Table => $t->bulkActions(...$acts),
        ];
        $head = static fn(array $acts): \Closure => static fn(): array => [
            'table',
            static fn(Table $t): Table => $t->headerActions(...$acts),
        ];
        $form = static fn(array $blocks): \Closure => static fn(): array => [
            'form',
            static fn(Form $f): Form => $f->schema(...$blocks),
        ];
        $ofRow = static fn(Book $book): bool => $book->in_print;

        yield 'an action that does nothing' => [
            $row([Action::make('a')]),
            'Action "a" does nothing; say what with run()',
        ];
        yield 'a link that leads nowhere' => [$row([LinkAction::make('a')]), 'leads nowhere'];
        yield 'a link for many' => [$bulk([LinkAction::make('a')->url('/r/x')]), 'several rows have several'];
        yield 'a row asked for where there is none' => [
            $head([Action::make('a')->run($run)->visible($ofRow)]),
            'table, visible() of Action "a" takes $book',
        ];
        yield 'words about one row over several' => [
            $bulk([Action::make('a')->run($run)->confirm(static fn(Book $book): string => $book->title)]),
            'confirm() of Action "a" takes $book',
        ];
        yield 'one row and all of them' => [
            $bulk([Action::make('a')->run(static fn(Book $book, array $rows): null => null)]),
            'takes one row and all of them',
        ];
        yield 'two of one name' => [
            $row([Action::make('a')->run($run), LinkAction::make('a')->url('/r/x')]),
            'two actions are called "a"',
        ];
        yield 'a colour that says nothing here' => [
            $row([Action::make('a')->run($run)->color('green')]),
            'red, gray or amber',
        ];
        yield 'a quiet one without a mark' => [
            $row([Action::make('a')->run($run)->quiet()]),
            'has no mark() to be seen by',
        ];
        yield 'a class without handle()' => [
            $row([Action::make('a')->run(\stdClass::class)]),
            'give a closure, or a class with a handle()',
        ];
        yield 'one for later without a queue' => [
            $row([Action::make('a')->run($run)->queued()]),
            'the application has no queue',
        ];
        yield 'to fill in nothing' => [
            $row([Action::make('a')->run($run)->fill(['x' => 1])]),
            'has fill() and no schema()',
        ];
        yield 'making a row on a row' => [$row([CreateAction::make()]), 'stands in headerActions()'];
        yield 'deleting in a head' => [$head([DeleteAction::make()]), 'there is none here'];
        yield 'a relation in the form of an action' => [
            $row([Action::make('a')->run($run)->schema(Select::make('author.name'))]),
            'there is no model here',
        ];
        yield 'what is unique in the form of an action' => [
            $row([Action::make('a')->run($run)->schema(TextInput::make('x')->unique())]),
            'writes no property of a model',
        ];
        yield 'a file kept in the form of an action' => [
            $row([Action::make('a')->run($run)->schema(Upload::make('x')->folder('y'))]),
            'whose run() is given the file',
        ];
        yield 'actions of a section in a form' => [
            $form([Section::make('S')->actions(Action::make('a')->run($run))->schema(TextInput::make('title'))]),
            'has actions(), which are for a page and not for a form',
        ];
        yield 'two of one name on a page' => [
            static fn(): array => [
                'infolist',
                static fn(Infolist $i): Infolist => $i->schema(
                    Section::make()->actions(Action::make('a')->run($run))->schema(Text::make('title')),
                )->actions(Action::make('a')->run($run)),
            ],
            'two actions of the page are called "a"',
        ];
        yield 'the key as a field' => [$form([TextInput::make('id')]), 'which nobody writes'];
        yield 'an address that is a number' => [$form([TextInput::make('size')->url()]), 'the property is a number'];
        yield 'a repeater of no relation' => [
            $form([Repeater::make('pages')->schema(TextInput::make('x'))]),
            'has no HasMany "pages"',
        ];
        yield 'a choice of what belongs to it' => [
            static fn(): array => ['writers', Select::make('books.title')],
            'are not chosen for it; write them with a Repeater',
        ];
        yield 'a repeater without fields' => [
            static fn(): array => ['writers', Repeater::make('books')],
            'has no fields',
        ];
        yield 'a live field in a repeater' => [
            static fn(): array => ['writers', Repeater::make('books')->schema(TextInput::make('title')->live())],
            'the fields of a Repeater are the same for all its rows',
        ];
        yield 'the form asked for in a repeater' => [
            static fn(): array => [
                'writers',
                Repeater::make('books')->schema(TextInput::make('title')->visible(
                    static fn(State $state): bool => true,
                )),
            ],
            'takes $state',
        ];
        yield 'what is hidden in a repeater' => [
            static fn(): array => ['writers', Repeater::make('books')->schema(TextInput::make('token'))],
            'is #[Hidden], and a row is written whole',
        ];
        yield 'more at least than at most' => [
            static fn(): array => [
                'writers',
                Repeater::make('books')->schema(TextInput::make('title'))->min(3)->max(2),
            ],
            'has from 3 to 2 rows',
        ];
        yield 'many for one value' => [
            $form([Select::make('title')->options(['a'])->many()]),
            'not a list kept with #[Json]',
        ];
        yield 'a radio that changes' => [
            $form([Radio::make('title')->options(static fn(State $state): array => [])]),
            'use a Select, which may change',
        ];
        yield 'a file in a number' => [$form([Upload::make('size')]), 'keeps a file\'s path in the property'];
        yield 'a size that is none' => [$form([Upload::make('cover')->max('big')]), 'write it as \'12 MB\''];
        yield 'a file larger than the server takes' => [
            $form([Upload::make('cover')->max('12 MB')]),
            'raise server.max_body',
        ];
        yield 'a kind that is none' => [$form([Upload::make('cover')->kinds('png')]), 'is no media type'];
        yield 'a disk that is none' => [$form([Upload::make('cover')->disk('moon')]), 'Upload "cover": '];
        yield 'stored, and nobody says which there is' => [
            $form([Upload::make('x')->store(static fn(File $file): null => null)]),
            'say it with current()',
        ];
        yield 'what stores takes no file' => [
            $form([Upload::make('x')
                ->store(static fn(Book $book): null => null)
                ->current(static fn(): null => null)]),
            'takes no file',
        ];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeStopsTheServerFromStarting(\Closure $say, string $message): void
    {
        [$part, $what] = $say();
        if ($part === 'writers') {
            ShelversForm::$block = $what;
            self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app(
                [ShelversForm::class],
                config: self::SERVER,
            )));
            return;
        }
        Library::${$part} = $what;
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app(
            [Library::class],
            config: self::SERVER,
        )));
    }

    private const array SERVER = ['server' => ['max_body' => 1_048_576]];

    public function testWhatAResourceDoesNotSayCanBeDoneHasNoButtonForIt(): void
    {
        foreach ([
            [
                ['create'],
                'table',
                static fn(Table $t): Table => $t->actions(EditAction::make()),
                'can be edited; add "edit"',
            ],
            [
                ['edit'],
                'table',
                static fn(Table $t): Table => $t->headerActions(CreateAction::make()),
                'can be created; add "create"',
            ],
            [
                ['edit'],
                'infolist',
                static fn(Infolist $i): Infolist => $i->actions(DeleteAction::make()),
                'can be deleted; add "delete"',
            ],
        ] as [$can, $part, $say, $message]) {
            $this->setUp();
            Library::$abilities = $can;
            Library::${$part} = $say;
            self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([Library::class])));
        }
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function misspelt(): iterable
    {
        yield 'query' => [Qeury::class, '::qeury() is read by nobody; did you mean query()?'];
        yield 'title' => [Titel::class, '::titles() is read by nobody; did you mean title()?'];
        yield 'infolist' => [Listing::class, '::infoLists() is read by nobody; did you mean infolist()?'];
        yield 'not public' => [Shy::class, '::badge() is read by Deck; make it public'];
        yield 'another answer' => [Wrong::class, '::title() gives int, and Deck reads string from it'];
    }

    #[DataProvider('misspelt')]
    public function testAMethodThatWasMeantToBeReadIsNoticed(string $class, string $message): void
    {
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([$class])));
    }

    public function testAResourceOfOneLineThatCanBeWrittenHasAFormAndItsButtons(): void
    {
        $app = $this->app([Plain::class]);
        $api = $this->api($app);
        self::assertSame(
            ['name' => 'create', 'label' => 'New book', 'mark' => 'plus-sign', 'link' => '/r/plain/new'],
            $api->get('/admin/api/r/plain')->json('header.0'),
        );
        self::assertSame(['edit', 'delete'], array_column($api->get('/admin/api/r/plain/1')->json('actions'), 'name'));
        $form = $api->get('/admin/api/r/plain/1/edit')->assertStatus(200);
        self::assertSame('Edit First <b>', $form->json('title'));
        self::assertSame(
            ['author_id', 'title', 'note', 'level', 'mood', 'in_print', 'size', 'price', 'cover', 'sold_at'],
            array_keys($form->json('form.values')),
        );
        self::assertStringNotContainsString('token', $form->body());
        $values = [
            ...$form->json('form.values'),
            'author_id' => '2',
            'mood' => '1',
            'price' => '9.99',
            'sold_at' => '',
            'in_print' => false,
        ];
        $api->patch('/admin/api/r/plain/1', [
            'values' => $values,
            'changed' => ['author_id', 'mood', 'price', 'sold_at', 'in_print'],
            'opened' => array_intersect_key(
                $form->json('form.values'),
                array_flip(['author_id', 'mood', 'price', 'sold_at', 'in_print']),
            ),
            'once' => 'abcdefghijklmnop',
        ])->assertStatus(200);
        $book = Book::findOrFail(1);
        self::assertSame([2, 1, 9.99, null, false], [
            $book->author_id,
            $book->mood->value,
            $book->price,
            $book->sold_at,
            $book->in_print,
        ]);
    }

    public function testWhatRunIsGivenAndWhatItGivesBack(): void
    {
        $seen = new \ArrayObject();
        Library::$table = static fn(Table $table): Table => $table
            ->actions(
                Action::make('note')
                    ->schema(
                        TextInput::make('pages')->numeric(),
                        DatePicker::make('on'),
                        Select::make('tags')->options(['a', 'b'])->many(),
                        MarkdownEditor::make('text'),
                        Upload::make('file'),
                    )
                    ->fill(static fn(Book $book): array => ['text' => "About {$book->title}", 'tags' => ['b']])
                    ->run(static function (Book $book, Data $data) use ($seen): string {
                        $seen[] = [
                            $book->id,
                            $data->pages,
                            $data->on?->format('Y-m-d'),
                            $data->tags,
                            $data->text,
                            $data->file?->contents(),
                        ];
                        return 'Noted';
                    }),
                Action::make('go')->run(static fn(): Done => Done::to('/r/library/2', 'Gone')),
                Action::make('run')->run(static fn(): Done => Done::to('javascript:alert(1)')),
                ViewAction::make(),
            )
            ->bulkActions(Action::make('all')->run(static function (array $rows) use ($seen): void {
                $seen[] = array_map(static fn(Book $book): int => $book->id, $rows);
            })->done(static fn(array $rows): string => 'never said'));
        $app = $this->app([Library::class]);
        $api = $this->api($app);
        $dialog = $api->get('/admin/api/act?resource=library&action=note&at=row&key=1')->assertStatus(200);
        self::assertSame(
            ['pages' => '', 'on' => '', 'tags' => ['b'], 'text' => 'About First <b>', 'file' => []],
            $dialog->json('form.values'),
        );
        $file = $api->request(
            'POST',
            '/admin/api/files',
            form: [
                'resource' => 'library',
                'action' => 'note',
                'at' => 'row',
                'key' => '1',
                'field' => 'file',
            ],
            files: ['file' => new UploadedFile(new Factory()->createStream('hello'), 5, UPLOAD_ERR_OK, '../a.txt')],
        );
        self::assertSame('a.txt', $file->assertStatus(200)->json('name'));
        self::assertArrayNotHasKey('image', $file->json());
        $note = [
            'pages' => '12',
            'on' => '2026-02-28',
            'tags' => ['a', 'b'],
            'text' => 'Hi',
            'file' => [$file->json('id')],
        ];
        self::assertSame(
            ['message' => 'Noted'],
            $this->act($api, 'note', 'row', ['1'], $note)->assertStatus(200)->json(),
        );
        self::assertSame([1, 12, '2026-02-28', ['a', 'b'], 'Hi', 'hello'], $seen[0]);
        // It is done with, so it is not there for a second time.
        $this->act($api, 'note', 'row', ['1'], $note)->assertStatus(422);
        self::assertSame(['message' => 'Gone', 'to' => '/r/library/2'], $this->act($api, 'go', 'row', ['1'])->json());
        self::assertSame([], (array) $this->act($api, 'run', 'row', ['1'])->json());
        $this->act($api, 'all', 'bulk', ['1', '2'])->assertStatus(200)->assertJson(
            'message',
            'All: done for 2 library.',
        );
        self::assertSame([1, 2], $seen[1]);
        self::assertSame('/r/library/1', $api->get('/admin/api/r/library?sort=')->json('rows.1.links.view'));
    }

    public function testARowIsDeletedOnlyAsItsPageDeletesIt(): void
    {
        Library::$infolist = static fn(Infolist $infolist): Infolist => $infolist
            ->schema(Text::make('title'))
            ->actions(DeleteAction::make()->run(static fn(Book $book) => $book->save(['title' => 'Kept']))->done(
                'Not gone',
            ));
        $api = $this->api($this->app([Library::class]));
        self::assertSame('Not gone', $api->delete('/admin/api/r/library/1')->assertStatus(200)->json('message'));
        self::assertSame('Kept', Book::find(1)?->title);
        Library::$infolist = static fn(Infolist $infolist): Infolist => $infolist
            ->schema(Text::make('title'))
            ->actions();
        $this
            ->api($this->app([Library::class]))
            ->delete('/admin/api/r/library/1')
            ->assertStatus(404);
    }

    public function testARowOutsideTheQueryCannotBeNamed(): void
    {
        $app = $this->app([Signed::class]);
        $api = $this->api($app);
        // Only the first has an author.
        $api->get('/admin/api/r/signed/2')->assertStatus(404);
        $api->get('/admin/api/r/signed/2/edit')->assertStatus(404);
        $values = ['values' => ['title' => 'x'], 'changed' => ['title'], 'once' => 'abcdefghijklmnop'];
        $api->patch('/admin/api/r/signed/2', $values)->assertStatus(404);
        $api->delete('/admin/api/r/signed/2')->assertStatus(404);
        foreach (['row', 'page'] as $at) {
            $this->act($api, 'delete', $at, ['2'], [], 'signed')->assertStatus(404);
            $api->get("/admin/api/act?resource=signed&action=delete&at={$at}&key=2")->assertStatus(404);
        }
        self::assertSame(
            ['2'],
            array_column($this->act($api, 'delete', 'bulk', ['2'], [], 'signed')->json('failed'), 'key'),
        );
        self::assertSame('Second', Book::findOrFail(2)->title);
    }

    public function testARelatedListLeavesOutWhoseItIs(): void
    {
        Library::$table = static fn(Table $table): Table => $table->columns(
            Text::make('title'),
            Text::make('author.name'),
            Text::make('author_id'),
            Text::make('note'),
        )->filters(SelectFilter::make('author.name'), SelectFilter::make('level'));
        $columns = static fn(Api $api): array => array_column(
            $api->get('/admin/api/part?resource=shelvers&key=1&id=0')->assertStatus(200)->json('columns'),
            'name',
        );
        Shelvers::$infolist = static fn(Infolist $i): Infolist => $i->schema(Related::make('books', Library::class));
        $api = $this->api($this->app([Shelvers::class, Library::class]));
        self::assertSame(['title', 'note'], $columns($api));
        self::assertSame(
            ['level'],
            array_column($api->get('/admin/api/part?resource=shelvers&key=1&id=0')->json('filters'), 'name'),
        );
        self::assertCount(4, $api->get('/admin/api/r/library')->json('columns'));
        // Changed otherwise it is still left out, and named it is there.
        Shelvers::$infolist = static fn(Infolist $i): Infolist => $i->schema(Related::make(
            'books',
            Library::class,
        )->table(static fn(Table $table): Table => $table->perPage(5)));
        self::assertSame(['title', 'note'], $columns($this->api($this->app([Shelvers::class, Library::class]))));
        Shelvers::$infolist = static fn(Infolist $i): Infolist => $i->schema(Related::make(
            'books',
            Library::class,
        )->table(static fn(Table $table): Table => $table->columns(Text::make('author.name'), Text::make('title'))));
        self::assertSame(['author.name', 'title'], $columns($this->api($this->app([Shelvers::class, Library::class]))));
    }

    public function testARowIsSavedInAWayOfItsOwn(): void
    {
        Library::$form = static fn(Form $form): Form => $form->schema(
            TextInput::make('title')->required(),
        )->saveWith(static function (Book $book, array $values, State $state): void {
            $book->save([...$values, 'note' => $state->isNew() ? 'new' : 'changed']);
        });
        $api = $this->api($this->app([Library::class]));
        $api->patch('/admin/api/r/library/1', [
            'values' => ['title' => 'T'],
            'changed' => ['title'],
            'opened' => ['title' => Book::findOrFail(1)->title],
            'once' => 'abcdefghijklmnop',
        ])->assertStatus(200);
        self::assertSame(['T', 'changed'], [Book::findOrFail(1)->title, Book::findOrFail(1)->note]);
        Library::$form = static fn(Form $form): Form => $form->schema(TextInput::make('title'))->saveWith(
            static fn(Book $book): null => null,
        );
        $api = $this->api($this->app([Library::class], config: ['app' => ['name' => 'T', 'debug' => true]]));
        $answer = $api->post('/admin/api/r/library', [
            'values' => ['title' => 'T'],
            'changed' => [],
            'once' => 'abcdefghijklmnop',
        ]);
        self::assertStringContainsString(
            'left the row unsaved',
            (string) $answer->assertStatus(500)->json('error.message'),
        );
    }

    public function testAnErrorOfOneRowIsInTheLogAndNotInTheAnswer(): void
    {
        Library::$table = static fn(Table $table): Table => $table->bulkActions(Action::make('break')->run(
            static fn(Book $book): never => throw new \RuntimeException('secret of the database'),
        ));
        $api = $this->api($this->app([Library::class]));
        $answer = $this->act($api, 'break', 'bulk', ['1', '2'])->assertStatus(200);
        self::assertSame('Break: done for 0 of 2 library.', $answer->json('message'));
        self::assertSame('Something went wrong. It is in the log.', $answer->json('failed.0.message'));
        self::assertStringNotContainsString('secret', $answer->body());
    }

    /**
     * One worker, the same objects, and each waits in the middle of the other.
     */
    public function testTwoPeopleWhoActAndSaveAtOnceEachDoTheirOwn(): void
    {
        Library::$form = static fn(Form $form): Form => $form->schema(TextInput::make('title')->clean(static function (
            string $value,
            Person $person,
            Pause $pause,
        ): string {
            $pause->here($person->id);
            return "{$value} of {$person->name}";
        }));
        Library::$table = static fn(Table $table): Table => $table->actions(Action::make(
            'note',
        )->schema(TextInput::make('text'))->run(static function (
            Book $book,
            Data $data,
            Person $person,
            Pause $pause,
        ): string {
            $pause->here($person->id);
            $book->save(['note' => "{$data->text} by {$person->name}"]);
            return "{$person->name} noted {$book->id}";
        }));
        $file = (string) tempnam(sys_get_temp_dir(), 'deck');
        $app = $this->app([Library::class], config: [
            'database' => ['connections' => ['main' => ['dsn' => "sqlite:{$file}"]]],
        ]);
        $ask = fn(string $person, string $key): array => [
            $this
                ->act($this->api($app, $person), 'note', 'row', [$key], ['text' => "Note {$key}"])
                ->assertStatus(200)
                ->json(),
            $this
                ->api($app, $person)
                ->patch("/admin/api/r/library/{$key}", [
                    'values' => ['title' => "Title {$key}"],
                    'changed' => ['title'],
                    'opened' => ['title' => Book::findOrFail((int) $key)->title],
                    'once' => 'the-same-name-of-both',
                ])
                ->assertStatus(200)
                ->json('to'),
        ];
        $rows = null;
        $answers = WorkerHarness::run([], static function ($worker) use ($ask, &$rows): array {
            $grace = $worker->spawn(static fn(): array => $ask('grace', '2'));
            $answers = [$ask('ada', '1'), $grace->await()];
            $rows = array_map(static fn(Book $book): array => [
                $book->title,
                $book->note,
            ], Book::query()->orderBy('id')->get());
            return $answers;
        });
        unlink($file);
        self::assertSame(['ada waits', 'grace waits'], array_slice($app->container->get(Pause::class)->log, 0, 2));
        self::assertSame(
            [
                [['message' => 'Ada noted 1'], '/r/library/1'],
                [['message' => 'Grace noted 2'], '/r/library/2'],
            ],
            $answers,
        );
        self::assertSame(
            [
                ['Title 1 of Ada',   'Note 1 by Ada'],
                ['Title 2 of Grace', 'Note 2 by Grace'],
            ],
            $rows,
        );
    }

    public function testThePressThatComesTwiceAtOnceIsDoneOnceAndAnsweredTwice(): void
    {
        Library::$table = static fn(Table $table): Table => $table->actions(Action::make('slow')->run(static function (
            Book $book,
            Person $person,
            Pause $pause,
        ): string {
            $pause->here($person->id);
            return 'Done ' . count($pause->log);
        }));
        // A worker has a connection of its own, so the rows are in a file.
        $file = (string) tempnam(sys_get_temp_dir(), 'deck');
        $app = $this->app([Library::class], config: [
            'database' => ['connections' => ['main' => ['dsn' => "sqlite:{$file}"]]],
        ]);
        $press = fn(): array => $this
            ->api($app)
            ->post('/admin/api/act', [
                'resource' => 'library',
                'action' => 'slow',
                'at' => 'row',
                'keys' => ['1'],
                'values' => (object) [],
                'once' => 'pressed-twice-at-once',
            ])
            ->assertStatus(200)
            ->json();
        $answers = WorkerHarness::run([], static function ($worker) use ($press): array {
            $second = $worker->spawn($press);
            return [$press(), $second->await()];
        });
        unlink($file);
        self::assertSame(['ada waits', 'ada goes on'], $app->container->get(Pause::class)->log);
        self::assertSame([['message' => 'Done 2'], ['message' => 'Done 2']], $answers);
    }

    /**
     * @param list<string> $keys
     * @param array<string, mixed> $values
     */
    private function act(
        Api $api,
        string $action,
        string $at,
        array $keys,
        array $values = [],
        string $resource = 'library',
    ): ApiResponse {
        return $api->post('/admin/api/act', [
            'resource' => $resource,
            'action' => $action,
            'at' => $at,
            'keys' => $keys,
            'values' => (object) $values,
            'once' => bin2hex(random_bytes(8)),
        ]);
    }
}

final class Library extends Resource
{
    public static ?\Closure $table = null;
    public static ?\Closure $infolist = null;
    public static ?\Closure $form = null;

    /** @var list<string> */
    public static array $abilities = [];
    public string $model = Book::class;

    public function __construct()
    {
        $this->can = self::$abilities;
    }

    public function table(Table $table): Table
    {
        return self::$table === null ? $table : (self::$table)($table);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return self::$infolist === null ? $infolist : (self::$infolist)($infolist);
    }

    public function form(Form $form): Form
    {
        return self::$form === null ? $form : (self::$form)($form);
    }
}

final class Shelvers extends Resource
{
    public static ?\Closure $infolist = null;
    public string $model = Author::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return self::$infolist === null ? $infolist : (self::$infolist)($infolist);
    }
}

final class ShelversForm extends Resource
{
    public static ?\Crab\Deck\Block $block = null;
    public string $model = Author::class;
    public array $can = ['edit'];

    public function form(Form $form): Form
    {
        return self::$block === null ? $form : $form->schema(self::$block);
    }
}

final class Plain extends Resource
{
    public string $model = Book::class;
    public array $can = ['create', 'edit', 'delete'];
}

final class Signed extends Resource
{
    public string $model = Book::class;
    public array $can = ['edit', 'delete'];

    public function query(\Crab\Tide\ModelQuery $books): \Crab\Tide\ModelQuery
    {
        return $books->whereNotNull('author_id');
    }

    public function table(Table $table): Table
    {
        return $table->actions(DeleteAction::make())->bulkActions(DeleteAction::make());
    }

    public function form(Form $form): Form
    {
        return $form->schema(TextInput::make('title'));
    }
}

final class Qeury extends Resource
{
    public string $model = Book::class;

    public function qeury(): void {}
}

final class Titel extends Resource
{
    public string $model = Book::class;

    public function titles(): void {}
}

final class Listing extends Resource
{
    public string $model = Book::class;

    public function infoLists(): void {}
}

final class Shy extends Resource
{
    public string $model = Book::class;

    protected function badge(): int
    {
        return 1;
    }
}

final class Wrong extends Resource
{
    public string $model = Book::class;

    public function title(Book $book): int
    {
        return $book->id;
    }
}
