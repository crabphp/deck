<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Schedule\Schedule;
use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\DatePicker;
use Crab\Deck\Input\DateTimePicker;
use Crab\Deck\Input\Radio;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Upload;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\Level;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Schedule\SchedulePlugin;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What Rebit's admin needed and Deck did not have.
 */
final class LackedTest extends PanelTestCase
{
    private const array SAIGON = ['deck' => ['zone' => 'Asia/Ho_Chi_Minh']];

    public function testDatesAreShownAndWrittenInThePanelsZoneAndKeptInTheApplications(): void
    {
        $app = $this->app([Dated::class], config: self::SAIGON);
        $api = $this->api($app);
        // It is 09:00 in the database, which is in UTC.
        $cells = $api->get('/admin/api/r/dated')->json('rows.1.cells');
        self::assertSame('22 Dec 2026, 16:00', $cells[0]['text']);
        self::assertSame('22 Dec 2026, 16:00', $cells[1]['tip']);
        self::assertSame('3 hours ago', $cells[1]['text']);
        $blocks = $api->get('/admin/api/r/dated/1')->json('blocks');
        self::assertSame(['16:00', '10:00', '22 Dec 2026'], array_column(array_column($blocks, 'value'), 'text'));
        $form = $api->get('/admin/api/r/dated/1/edit')->assertStatus(200);
        self::assertSame('2026-12-22T16:00', $form->json('form.values.sold_at'));
        self::assertSame('Asia/Ho_Chi_Minh', $form->json('blocks.0.zone'));
        $save = static fn(string $at) => $api->patch('/admin/api/r/dated/1', [
            'values' => ['sold_at' => $at],
            'changed' => ['sold_at'],
            'opened' => ['sold_at' => '2026-12-22T16:00'],
            'once' => bin2hex(random_bytes(8)),
        ])->assertStatus(200);
        $save('2026-12-23T01:30');
        self::assertSame('2026-12-22 18:30:00', $this->soldAt($app));
    }

    public function testADayIsTheSameDayInEveryZone(): void
    {
        $app = $this->app([Days::class], config: ['deck' => ['zone' => 'America/Los_Angeles']]);
        $app->container->get(Database::class)->execute("update books set sold_at = '2026-12-24 00:00:00'");
        $api = $this->api($app);
        self::assertSame('2026-12-24', $api->get('/admin/api/r/days/1/edit')->json('form.values.sold_at'));
        self::assertSame('24 Dec 2026', $api->get('/admin/api/r/days/1')->json('blocks.0.value.text'));
        $api->patch('/admin/api/r/days/1', [
            'values' => ['sold_at' => '2026-12-25'],
            'changed' => ['sold_at'],
            'opened' => ['sold_at' => '2026-12-24'],
            'once' => 'aaaaaaaaaaaaaaaa',
        ])->assertStatus(200);
        self::assertSame('2026-12-25 00:00:00', $this->soldAt($app));
        self::assertStringContainsString('is a day, which is in no time zone', $this->refusal(
            static fn() => DatePicker::make('a')->zone('UTC'),
        ));
    }

    public function testAZoneThereIsNotStopsTheServerFromStarting(): void
    {
        $this->expectException(\Crab\Contracts\Config\InvalidSettings::class);
        $this->app([], config: ['deck' => ['zone' => 'Mars/Olympus']]);
    }

    public function testMarkdownIsShownAsItIsMeant(): void
    {
        $value = $this->drawn(Text::make('title')->markdown())['value'];
        self::assertSame('First <b>', $value['text']);
        self::assertSame("<p>First &lt;b&gt;</p>\n", $value['html']);
        self::assertNull($this->drawn(Text::make('note')->markdown(), 2)['value']);
        foreach ([
            'has limit(), which is for a line of words' => Text::make('title')->markdown()->limit(5),
            'markdown() and' => Text::make('title')
                ->format(static fn(string $value): string => $value)
                ->markdown(),
            'markdown(), which is for string' => Text::make('size')->markdown(),
        ] as $message => $text) {
            self::assertStringContainsString($message, str_replace(
                'format() and markdown()',
                'markdown() and',
                $this->refusal(fn(): array => $this->drawn($text)),
            ));
        }
    }

    public function testAPictureStandsWhereThereIsNone(): void
    {
        $image = Image::make('cover')->fallback(static fn(Book $book): string => "https://a.com/{$book->id}.png");
        self::assertSame('https://example.com/a.png', $this->drawn($image)['value']['image']);
        $app = $this->app([Covers::class]);
        $app->container->get(Database::class)->execute('update books set cover = null where id = 2');
        $api = $this->api($app);
        $drawn = $api->get('/admin/api/r/covers/2')->json('blocks.0');
        self::assertSame(['text' => 'Cover', 'image' => 'https://a.com/2.png'], $drawn['value']);
        self::assertArrayNotHasKey('placeholder', $drawn);
        self::assertSame('https://a.com/2.png', $api->get('/admin/api/r/covers')->json('rows.0.cells.0.image'));
        self::assertNull($this->drawn(Image::make('note')->fallback('javascript:alert(1)'), 2)['value']);
    }

    public function testASectionHasASentenceARadioALineAndAPictureAShape(): void
    {
        $form = $this->api($this->app([Shapely::class]))->get('/admin/api/r/shapely/new')->assertStatus(200);
        self::assertSame('What it is', $form->json('blocks.0.text'));
        self::assertTrue($form->json('blocks.0.in.0.inline'));
        self::assertSame(['width' => 16, 'height' => 9], $form->json('blocks.0.in.1.cut'));
        self::assertTrue($form->json('blocks.0.in.2.cut'));
        self::assertStringContainsString('add images()', $this->refusal(fn() => Upload::make(
            'cover',
        )->cut()->prepare($this->place('form'))));
        self::assertStringContainsString('in a shape of no size', $this->refusal(fn() => Upload::make('cover')
            ->images()
            ->cut(16)
            ->prepare($this->place('form'))));
    }

    public function testAModelIsCalledAsAClosureSaysAndFoundByAllItsWords(): void
    {
        $app = $this->authors(60);
        $api = $this->api($app);
        $list = $api->get('/admin/api/r/called?filter[author.name]=3')->assertStatus(200);
        $filter = $list->json('filters.0');
        self::assertTrue($filter['search']);
        self::assertSame([['value' => '3', 'label' => 'Same (#3)']], $filter['options'], 'Only what is chosen.');
        self::assertSame('3', $filter['value']);
        self::assertSame([], $api->get('/admin/api/r/called')->json('filters.0.options'));
        $options = static fn(string $q, string $of = 'filter=author.name'): array => $api
            ->get("/admin/api/options?resource=called&{$of}&q=" . rawurlencode($q))
            ->assertStatus(200)
            ->json('options');
        self::assertCount(50, $options(''));
        self::assertSame([['value' => '57', 'label' => 'Same (#57)']], $options('same 57'));
        self::assertSame([], $options('%'));
        self::assertSame([['value' => '57', 'label' => 'Same (#57)']], $options('57', 'field=author_id'));
        $api->get('/admin/api/options?resource=called&filter=level')->assertStatus(422);
        $api->get('/admin/api/options?resource=called&filter=none')->assertStatus(422);
        $api->get('/admin/api/options?resource=none&filter=author.name')->assertStatus(404);
        $api->get('/admin/api/options?resource=called&filter=author.name&key=1')->assertStatus(422);
        $api->get('/admin/api/r/called?filter[author.name]=999')->assertStatus(422);
    }

    public function testFewAreAllSent(): void
    {
        $filter = $this->api($this->app([Called::class]))->get('/admin/api/r/called')->json('filters.0');
        self::assertArrayNotHasKey('search', $filter);
        self::assertSame(['Ada (#1)', 'Grace (#2)'], array_column($filter['options'], 'label'));
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function mistakes(): iterable
    {
        $label = static fn(Author $author): string => $author->name;
        yield 'searched in what is hidden' => [
            static fn(): Select => Select::make('author.name')->optionLabel($label, 'secret'),
            'has no text or number "secret" to search in',
        ];
        yield 'a label of what is no model' => [
            static fn(): Select => Select::make('level')->optionLabel($label),
            'is for the rows of another model',
        ];
        yield 'a label given another model' => [
            static fn(): Select => Select::make('author.name')->optionLabel(static fn(Book $book): string => ''),
            'optionLabel() of Select "author.name" takes $book',
        ];
        yield 'called by what is hidden' => [
            static fn(): Select => Select::make('author.secret'),
            'has no "secret" to be chosen by',
        ];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeInALabelIsFound(\Closure $make, string $message): void
    {
        self::assertStringContainsString($message, $this->refusal(fn() => $make()->prepare($this->place('form'))));
    }

    public function testDeckCleansByTheApplicationsSchedule(): void
    {
        $app = new App(new \Crab\Config\Config([
            'app' => ['debug' => true],
            'database' => ['connections' => ['main' => ['dsn' => 'sqlite::memory:']]],
            'cache' => ['store' => 'array'],
            'storage' => ['default' => 'memory', 'disks' => ['memory' => ['driver' => 'memory']]],
        ]));
        $app->register(
            new \Crab\Cache\CachePlugin(),
            new \Crab\Database\DatabasePlugin(),
            new \Crab\Storage\StoragePlugin(),
            new SchedulePlugin(),
            new \Crab\Tide\TidePlugin(),
            new \Crab\Deck\DeckPlugin(),
        );
        $tasks = $app->container->get(Schedule::class)->tasks();
        self::assertCount(1, $tasks);
        self::assertStringContainsString('deck:clean', $tasks[0]->named());
    }

    private function authors(int $to): App
    {
        $app = $this->app([Called::class]);
        $app
            ->container
            ->get(Database::class)
            ->table('authors')
            ->insertMany(array_map(
                static fn(int $id): array => ['id' => $id, 'name' => 'Same', 'secret' => ''],
                range(3, $to),
            ));
        return $app;
    }

    private function soldAt(App $app): string
    {
        return (string) $app->container->get(Database::class)->first(
            'select sold_at from books where id = 1',
        )['sold_at'];
    }
}

final class Dated extends Resource
{
    public string $model = Book::class;
    public array $can = ['edit'];

    public function table(Table $table): Table
    {
        return $table->columns(Text::make('sold_at'), Text::make('title')->label('x'), Text::make('note'))->columns(
            Text::make('sold_at'),
            \Crab\Deck\Show\Computed::make('ago', static fn(array $rows): array => array_map(
                static fn(Book $book): ?\DateTimeImmutable => $book->sold_at,
                $rows,
            ))->since(),
        );
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Text::make('sold_at')->dateTime('H:i'),
            Text::make('paris')
                ->state(static fn(Book $book): ?\DateTimeImmutable => $book->sold_at)
                ->dateTime('H:i')
                ->zone('Europe/Paris'),
            Text::make('day')
                ->state(static fn(Book $book): ?\DateTimeImmutable => $book->sold_at)
                ->dateTime('j M Y'),
        );
    }

    public function form(Form $form): Form
    {
        return $form->schema(DateTimePicker::make('sold_at'));
    }
}

final class Days extends Resource
{
    public string $model = Book::class;
    public array $can = ['edit'];

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(Text::make('sold_at')->dateTime('j M Y')->zone('UTC'));
    }

    public function form(Form $form): Form
    {
        return $form->schema(DatePicker::make('sold_at'));
    }
}

final class Covers extends Resource
{
    public string $model = Book::class;

    public function table(Table $table): Table
    {
        return $table->columns(self::cover());
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(self::cover());
    }

    private static function cover(): Image
    {
        return Image::make('cover')
            ->placeholder('None')
            ->fallback(static fn(Book $book): string => "https://a.com/{$book->id}.png");
    }
}

final class Shapely extends Resource
{
    public string $model = Book::class;
    public array $can = ['create'];

    public function form(Form $form): Form
    {
        return $form->schema(
            Section::make('Book')
                ->text('What it is')
                ->schema(
                    Radio::make('level')->inline()->default(Level::HardMode),
                    Upload::make('cover')->images()->cut(16, 9),
                    Upload::make('note')->images()->cut(),
                    TextInput::make('title'),
                ),
        );
    }
}

final class Called extends Resource
{
    public string $model = Book::class;
    public array $can = ['create'];

    public function table(Table $table): Table
    {
        $label = static fn(Author $author): string => "{$author->name} (#{$author->id})";
        return $table->columns(Text::make('title'))->filters(
            SelectFilter::make('author.name')->optionLabel($label, 'name', 'id'),
            SelectFilter::make('level'),
        );
    }

    public function form(Form $form): Form
    {
        return $form->schema(Select::make('author.name')->optionLabel(
            static fn(Author $author): string => "{$author->name} (#{$author->id})",
            'name',
            'id',
        ));
    }
}
