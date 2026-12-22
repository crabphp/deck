<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Block;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Input\DateTimePicker;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Refused;
use Crab\Deck\Show\Text;
use Crab\Deck\Tests\Support\PanelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FormTest extends PanelTestCase
{
    private const array EMPTY = [
        'title' => '',
        'note' => '',
        'in_print' => false,
        'sold_at' => '',
        'level' => '',
        'cover' => '',
    ];

    public function testANewFormSaysWhatItHoldsAndWhatIsShown(): void
    {
        $open = $this->form()->open($this->given('ada'), $this->files());
        self::assertEquals((object) [...self::EMPTY, 'note' => 'Hello Ada'], $open['values']);
        self::assertSame(['2', '4.0'], $open['state']['hidden']);
        self::assertSame(['title', 'level'], $open['state']['required']);
        self::assertSame('text-input', $open['blocks'][0]['is']);
        self::assertTrue($open['blocks'][0]['live']);
        self::assertSame('UTC', $open['blocks'][2]['zone']);
        // The enum's cases, said by nobody.
        self::assertSame(
            [['value' => 'beginner', 'label' => 'Easy'], ['value' => 'hard', 'label' => 'Hard!']],
            $open['blocks'][3]['options'],
        );
    }

    public function testASwitchSaysAtOnceWhatItShowsAndRequires(): void
    {
        $switches = (array) $this->form()->open($this->given('ada'), $this->files())['state']['switches'];
        self::assertSame(
            [
                'on' => ['hidden' => ['4.0'], 'required' => ['title', 'sold_at', 'level']],
                'off' => ['hidden' => ['2', '4.0'], 'required' => ['title', 'level']],
            ],
            $switches['in_print'],
        );
    }

    public function testAChangeSetsAnotherFieldUnlessThePersonChangedIt(): void
    {
        $title = [...self::EMPTY, 'title' => 'New'];
        self::assertEquals((object) ['note' => 'NEW'], $this->change($title, ['title'])['set']);
        self::assertEquals((object) [], $this->change($title, ['title'], ['title', 'note'])['set']);
        // What it holds already is not said again.
        self::assertEquals((object) [], $this->change([...$title, 'note' => 'NEW'], ['title'])['set']);
    }

    public function testAChoiceChangesWhatAnotherOffersAndDropsWhatIsNotOfferedNow(): void
    {
        $sent = [...self::EMPTY, 'level' => 'hard', 'cover' => 'soft'];
        $answer = $this->change($sent, ['level']);
        self::assertEquals((object) ['cover' => ''], $answer['set']);
        self::assertSame(['2'], $answer['state']['hidden']);
        self::assertEquals(
            (object) ['cover' => [['value' => 'metal', 'label' => 'Metal'], ['value' => 'wood', 'label' => 'Wood']]],
            $answer['state']['options'],
        );
        self::assertEquals((object) [], $this->change([...$sent, 'cover' => 'wood'], ['level'])['set']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<mixed>, list<mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'an unknown field' => [[...self::EMPTY, 'is_admin' => true], ['title'], [], 'no field "is_admin"'];
        yield 'a property that is no field' => [[...self::EMPTY, 'token' => 'x'], ['title'], [], 'no field "token"'];
        yield 'an unknown field that changed' => [self::EMPTY, ['nothing'], [], 'no field "nothing"'];
        yield 'a field that is not live' => [self::EMPTY, ['note'], [], '"note" is not live'];
        yield 'an unknown field changed by hand' => [self::EMPTY, ['title'], ['nothing'], 'no field "nothing"'];
        yield 'a field left out' => [['title' => 'x'], ['title'], [], '"note" is missing'];
        yield 'a number for text' => [[...self::EMPTY, 'title' => 7], ['title'], [], '"title" takes text'];
        yield 'a list for text' => [[...self::EMPTY, 'title' => ['a']], ['title'], [], '"title" takes text'];
        yield 'text for a switch' => [[...self::EMPTY, 'in_print' => 'yes'], ['title'], [], 'takes yes or no'];
        yield 'a day that is none' => [
            [...self::EMPTY, 'sold_at' => '2026-02-30T10:00'],
            ['title'],
            [],
            'takes a date and time',
        ];
    }

    /**
     * @param array<string, mixed> $sent
     * @param list<mixed> $changed
     * @param list<mixed> $byHand
     */
    #[DataProvider('refused')]
    public function testWhatIsNotDescribedIsRefused(array $sent, array $changed, array $byHand, string $message): void
    {
        $said = '';
        try {
            $this->change($sent, $changed, $byHand);
        } catch (Refused $error) {
            self::assertSame(422, $error->status);
            $said = $error->getMessage();
        }
        self::assertStringContainsString($message, $said);
    }

    public function testAFieldThatIsNotForThisPersonIsNeitherSentNorTaken(): void
    {
        $form = $this->prepared(
            TextInput::make('title')->live(static fn(State $state) => $state->set('note', 'set by the title')),
            Section::make('For staff')
                ->visible(static fn(Person $person): bool => $person->id === 'staff')
                ->schema(TextInput::make('note')->default('for staff')),
        );
        $staff = $this->given('staff');
        $guest = $this->given('guest');
        self::assertCount(2, $form->open($staff, $this->files())['blocks']);
        self::assertStringNotContainsStringIgnoringCase(
            'staff',
            (string) json_encode($form->open($guest, $this->files())),
        );
        $changed = $form->change($staff, ['title' => 'a', 'note' => ''], ['title'], []);
        self::assertEquals((object) ['note' => 'set by the title'], $changed['set']);
        // The guest's title still runs, and what it set elsewhere is not told.
        self::assertEquals((object) [], $form->change($guest, ['title' => 'a'], ['title'], [])['set']);
        $this->expectException(Refused::class);
        $form->change($guest, ['title' => 'a', 'note' => 'x'], ['title'], []);
    }

    /**
     * @return iterable<string, array{\Closure(): list<Block>, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'what shows a value' => [
            static fn(): array => [Text::make('title')],
            'Books, form: Text "title" cannot stand here; it shows a value',
        ];
        yield 'no such property' => [static fn(): array => [TextInput::make('titel')], 'has no "titel" to write'];
        yield 'two of one name' => [
            static fn(): array => [TextInput::make('title'), Section::make()->schema(Textarea::make('title'))],
            'two fields write "title"',
        ];
        yield 'a switch for text' => [
            static fn(): array => [Toggle::make('title')],
            'for yes or no, and the property is string',
        ];
        yield 'a date for text' => [static fn(): array => [DateTimePicker::make('title')], 'is for a date'];
        yield 'text for a switch' => [static fn(): array => [TextInput::make('in_print')], 'is for text or a number'];
        yield 'a select of nothing' => [static fn(): array => [Select::make('title')], 'offers nothing'];
        // It would be asked once, and then show what the form held before.
        yield 'a label that would need the form\'s state' => [
            static fn(): array => [TextInput::make('title')->label(static fn(State $state): string => $state->note)],
            'label() of TextInput "title" takes $state',
        ];
        yield 'a note that would' => [
            static fn(): array => [Note::make(static fn(State $state): string => $state->note)],
            'text() of Note takes $state',
        ];
    }

    /**
     * @param \Closure(): list<Block> $blocks
     */
    #[DataProvider('mistakes')]
    public function testAMistakeIsSaidWhenThePanelIsDescribed(\Closure $blocks, string $message): void
    {
        self::assertStringContainsString($message, $this->refusal(fn(): Form => $this->prepared(...$blocks())));
    }

    public function testTheStateRefusesAFieldTheFormDoesNotHave(): void
    {
        $state = new State(['title' => 'a'], ['title']);
        self::assertTrue($state->byHand('title'));
        self::assertStringContainsString(
            'no field "titel"; it has title',
            $this->refusal(static fn() => $state->titel),
        );
        self::assertStringContainsString('no field "x"', $this->refusal(static fn() => $state->set('x', 1)));
        self::assertStringContainsString('set(\'title\'', $this->refusal(static fn() => $state->title = 'b'));
    }

    private function form(): Form
    {
        return $this->prepared(
            TextInput::make('title')
                ->required()
                ->live(static fn(State $state) => $state->byHand('note')
                    ? null
                    : $state->set('note', strtoupper((string) $state->title))),
            Textarea::make('note')->default(static fn(Person $person): string => "Hello {$person->name}"),
            DateTimePicker::make('sold_at')
                ->visible(static fn(State $state): bool => $state->in_print)
                ->required(static fn(State $state): bool => $state->in_print),
            Select::make('level')->required()->live(),
            Section::make('More')->schema(
                Select::make('cover')
                    ->options(static fn(State $state): array => $state->level === 'hard' ? ['metal', 'wood'] : ['soft'])
                    ->visible(static fn(State $state): bool => $state->level !== null),
                Toggle::make('in_print')->live(),
            ),
        );
    }

    private function prepared(Block ...$blocks): Form
    {
        return new Form()
            ->schema(...$blocks)
            ->prepare($this->place('form'));
    }

    /**
     * @param array<string, mixed> $sent
     * @param list<mixed> $changed
     * @param list<mixed> $byHand
     * @return array{set: object, state: array<string, mixed>}
     */
    private function change(array $sent, array $changed, array $byHand = []): array
    {
        return $this->form()->change($this->given('ada'), $sent, $changed, $byHand);
    }
}
