<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Block;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Columns;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Show\Words;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\PanelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ShowTest extends PanelTestCase
{
    /**
     * @return iterable<string, array{Block, array<string, mixed>|null}>
     */
    public static function values(): iterable
    {
        yield 'text' => [Text::make('title'), ['text' => 'First <b>']];
        yield 'a number' => [Text::make('size'), ['text' => '1,468,006']];
        yield 'a key is not an amount' => [Text::make('author_id'), ['text' => '1']];
        yield 'a fraction' => [Text::make('price'), ['text' => '12.5']];
        yield 'yes or no' => [Text::make('in_print'), ['text' => 'Yes']];
        yield 'an enum\'s own label' => [Text::make('level'), ['text' => 'Hard!']];
        yield 'an enum\'s case' => [Text::make('mood'), ['text' => 'Good mood']];
        yield 'a date' => [Text::make('sold_at'), ['text' => '22 Dec 2026, 09:00']];
        yield 'a date, in a form' => [Text::make('sold_at')->dateTime('Y'), ['text' => '2026']];
        yield 'an array' => [Text::make('meta'), ['text' => '{"pages":320,"tags":["php","é"]}']];
        yield 'how long ago' => [
            Text::make('sold_at')->since(),
            ['text' => '3 hours ago', 'tip' => '22 Dec 2026, 09:00'],
        ];
        yield 'bytes' => [Text::make('size')->fileSize(), ['text' => '1.4 MB']];
        yield 'cut short, and whole when pointed at' => [
            Text::make('note')->limit(7),
            ['text' => 'A long…', 'tip' => 'A long note about it'],
        ];
        yield 'not cut' => [Text::make('note')->limit(20), ['text' => 'A long note about it']];
        yield 'a badge by its value' => [
            Text::make('level')->badge(['hard' => 'red']),
            ['text' => 'Hard!', 'badge' => 'red'],
        ];
        yield 'a badge not in the map' => [
            Text::make('level')->badge(['beginner' => 'red']),
            ['text' => 'Hard!', 'badge' => 'gray'],
        ];
        yield 'a closure is given the row and the value' => [
            Text::make('title')
                ->format(static fn(string $value, Book $book): string => "{$value} by {$book->author?->name}")
                ->color(static fn(Book $book): string => $book->in_print ? 'green' : 'red')
                ->icon('star')
                ->tooltip('A tip')
                ->copyable()
                ->link('/books/1'),
            [
                'text' => 'First <b> by Ada',
                'color' => 'green',
                'icon' => 'star',
                'link' => '/books/1',
                'copy' => 'First <b> by Ada',
                'tip' => 'A tip',
            ],
        ];
        yield 'an address a browser would run is no link' => [
            Text::make('title')->link("java\nscript:alert(1)"),
            ['text' => 'First <b>'],
        ];
        yield 'another model\'s value' => [Text::make('author.name'), ['text' => 'Ada']];
        yield 'an icon' => [
            Icon::make('in_print')->yesNo(),
            ['text' => 'Yes', 'icon' => 'tick-02', 'color' => 'green'],
        ];
        yield 'an icon for a value there is' => [
            Icon::make('cover')->yesNo(),
            ['text' => 'Yes', 'icon' => 'tick-02', 'color' => 'green'],
        ];
        yield 'an icon by its value' => [
            Icon::make('level')->icon(['hard' => 'alert-02'])->color(['hard' => 'orange']),
            ['text' => 'Hard!', 'icon' => 'alert-02', 'color' => 'orange'],
        ];
        yield 'an image' => [
            Image::make('cover')->label('The cover'),
            ['text' => 'The cover', 'image' => 'https://example.com/a.png'],
        ];
        yield 'an image that would be run' => [
            Image::make('cover')->format(static fn(): string => 'data:text/html,x'),
            ['text' => 'Cover'],
        ];
        yield 'json, a value to a line' => [
            Code::make('meta')->copyable(),
            [
                'text' => "{\n    \"pages\": 320,\n    \"tags\": [\n        \"php\",\n        \"é\"\n    ]\n}",
                'code' => 'json',
                'copy' => "{\n    \"pages\": 320,\n    \"tags\": [\n        \"php\",\n        \"é\"\n    ]\n}",
            ],
        ];
        yield 'code' => [Code::make('title'), ['text' => 'First <b>', 'code' => 'text']];
    }

    public function testAnIconSaysThatThereIsNoValue(): void
    {
        $drawn = $this->drawn(Icon::make('sold_at')->yesNo(), 2);
        self::assertSame(['text' => 'No', 'icon' => 'cancel-01'], $drawn['value']);
    }

    /**
     * @param array<string, mixed>|null $value
     */
    #[DataProvider('values')]
    public function testAValueIsWrittenByItsTypeAndItsOptions(Block $block, ?array $value): void
    {
        // The closure above reads the author too, so it is asked for.
        $drawn = $this->drawn(Section::make()->schema($block, Text::make('author.name')));
        self::assertSame($value, $drawn['in'][0]['value']);
    }

    public function testNoValueIsNullWithItsPlaceholderAndItsClosuresAreNotAsked(): void
    {
        $text = Text::make('note')
            ->placeholder('None')
            ->format(static fn(string $value): string => strtoupper($value));
        self::assertSame(
            ['is' => 'text', 'name' => 'note', 'label' => 'Note', 'value' => null, 'placeholder' => 'None'],
            $this->drawn($text, book: 2),
        );
        self::assertNull($this->drawn(Text::make('author.name'), book: 2)['value']);
    }

    public function testACountIsReadWithTheRow(): void
    {
        $infolist = new Infolist()
            ->schema(Text::make('books_count'))
            ->prepare($this->place('infolist', Author::class));
        $row = $infolist->read(Author::query(), 1);
        self::assertInstanceOf(Author::class, $row);
        self::assertSame(1, $row->books_count);
    }

    public function testEachMethodGivesACopyAndLeavesTheFirstAlone(): void
    {
        $text = Text::make('title');
        $short = $text->limit(3)->label('Short');
        self::assertSame('First <b>', $this->drawn($text)['value']['text']);
        self::assertSame('Title', $this->drawn($text)['label']);
        self::assertSame('Fir…', $this->drawn($short)['value']['text']);
        $section = Section::make('One');
        self::assertNotSame($section, $section->schema($text));
        self::assertSame([], $section->blocks());
    }

    public function testAComponentOfTheApplicationIsAClassThatExtendsOne(): void
    {
        self::assertSame(
            [
                'is' => 'text',
                'name' => 'level',
                'label' => 'Difficulty',
                'value' => ['text' => 'HARD!', 'badge' => 'red'],
            ],
            $this->drawn(LevelBadge::make()),
        );
        // It is still a Text, so what a Text can do is still said where it is used.
        self::assertSame('Mode', $this->drawn(LevelBadge::make()->label('Mode'))['label']);
    }

    public function testWhatIsNotVisibleIsNotSent(): void
    {
        $drawn = $this->drawn(Section::make()->schema(
            Text::make('title')->visible(static fn(Book $book): bool => $book->id === 2),
            Text::make('note')->visible(false),
            Note::make(static fn(Book $book): string => "No {$book->id}")->color('blue'),
        ));
        self::assertSame([['is' => 'note', 'text' => 'No 1', 'color' => 'blue']], $drawn['in']);
    }

    /**
     * @return iterable<string, array{\Closure(): Block, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'a misspelt property' => [
            static fn(): Block => Text::make('titel'),
            'Books, infolist: Text "titel": ' . Book::class . ' has no "titel" to show; it has id, author_id, title',
        ];
        yield 'a hidden property' => [static fn(): Block => Text::make('token'), 'is #[Hidden], and is never shown'];
        yield 'a hidden property of another model' => [
            static fn(): Block => Text::make('author.secret'),
            'is #[Hidden], and is never shown',
        ];
        yield 'no such relation' => [static fn(): Block => Text::make('writer.name'), 'has no relation "writer"'];
        yield 'fileSize() of text' => [
            static fn(): Block => Text::make('title')->fileSize(),
            'fileSize(), which is for int or float, and the property is string',
        ];
        yield 'since() of a number' => [static fn(): Block => Text::make('size')->since(), 'which is for date'];
        yield 'two ways to write it' => [
            static fn(): Block => Text::make('sold_at')->since()->dateTime(),
            'since() and dateTime(), and is written one way',
        ];
        yield 'a colour that is none' => [
            static fn(): Block => Text::make('level')->badge(['hard' => 'pink']),
            'badge() of Text "level": "pink" is not a colour',
        ];
        yield 'a case the enum does not have' => [
            static fn(): Block => Text::make('level')->badge(['hrad' => 'red']),
            'names "hrad", which',
        ];
        yield 'yesNo() of text' => [static fn(): Block => Icon::make('title')->yesNo(), 'not bool'];
        yield 'an icon that says nothing' => [
            static fn(): Block => Icon::make('level'),
            'needs either yesNo() or icon()',
        ];
        yield 'a closure that asks for what is not there' => [
            static fn(): Block => Section::make('Deep')->schema(Text::make('title')->visible(
                static fn(Author $author): bool => true,
            )),
            'Books, infolist, visible() of Text "title" takes $author',
        ];
        yield 'an input' => [
            static fn(): Block => TextInput::make('title'),
            'TextInput "title" cannot stand here; it edits a value, for a form',
        ];
        yield 'a closed section without a title' => [
            static fn(): Block => Section::make()->closed(),
            'no title to open it by',
        ];
        yield 'too many columns' => [static fn(): Block => Columns::make(9), 'from 1 to 4'];
        yield 'an aside in a section' => [
            static fn(): Block => Section::make()->schema(Aside::make('Record')),
            'Aside "Record" is inside another block',
        ];
    }

    /**
     * @param \Closure(): Block $block
     */
    #[DataProvider('mistakes')]
    public function testAMistakeIsSaidWhenThePanelIsDescribed(\Closure $block, string $message): void
    {
        $said = $this->refusal(fn(): Infolist => new Infolist()
            ->schema($block())
            ->prepare($this->place('infolist')));
        self::assertStringContainsString($message, $said);
    }

    public function testLongAgoAndSoonAreInOneUnit(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        foreach ([
            '+0 seconds' => 'just now',
            '-50 seconds' => '1 minute ago',
            '-119 minutes' => '1 hour ago',
            '-47 hours' => '1 day ago',
            '-70 days' => '2 months ago',
            '-3 years' => '3 years ago',
            '+2 days' => 'in 2 days',
        ] as $when => $words) {
            self::assertSame($words, Words::since($now->modify($when), $now), $when);
        }
    }

    public function testFileSizesAndLabels(): void
    {
        self::assertSame(['0 B', '1,023 B', '1.0 KB', '700 MB', '2.0 GB'], array_map(Words::fileSize(...), [
            0,
            1023,
            1024,
            734_003_200,
            2_147_483_648,
        ]));
        self::assertSame(['Created at', 'Author name', 'Battle results', 'Published at'], array_map(Words::label(...), [
            'created_at',
            'author.name',
            'BattleResults',
            'publishedAt',
        ]));
    }
}

final class LevelBadge extends Text
{
    public static function make(string $name = 'level'): static
    {
        return parent::make($name)
            ->label('Difficulty')
            ->badge(['hard' => 'red'])
            ->format(static fn(Support\Level $value): string => strtoupper($value->label()));
    }
}
