<?php

declare(strict_types=1);

namespace Crab\Deck\Tests\Support;

use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Layout\Note;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Show\Text;
use Crab\Engine\Async\Async;
use Crab\Engine\EventLoop;

/**
 * A wait in the middle of drawing, long enough for another request to run in the same worker.
 */
final class Pause
{
    /**
     * @var list<string>
     */
    public array $log = [];

    public function here(string $who): void
    {
        $this->log[] = "{$who} waits";
        Async::sleep(EventLoop::current(), $who === 'ada' ? 0.05 : 0.02);
        $this->log[] = "{$who} goes on";
    }
}

final class Books extends Resource
{
    public string $model = Book::class;
    public array $can = ['create'];

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Text::make('title')->format(static function (Book $book, Person $person, Pause $pause): string {
                $before = "{$person->name} {$book->id}";
                $pause->here($person->id);
                return "{$before}, then {$person->name} {$book->id}";
            }),
            Text::make('id')->visible(static fn(Person $person): bool => $person->id === 'ada'),
            Note::make(static fn(Book $book, Person $person): string => "{$person->name} reads {$book->id}"),
        );
    }

    public function form(Form $form): Form
    {
        return $form->schema(TextInput::make('title')->live(static function (
            State $state,
            Person $person,
            Pause $pause,
        ): void {
            $title = $state->title;
            $pause->here($person->id);
            $state->set('note', "{$person->name}: {$title}, {$state->title}");
        }), TextInput::make('note')->required(static fn(State $state): bool => $state->title === 'by ada'));
    }
}

/**
 * It can only be looked at, and has no infolist yet.
 */
final class Authors extends Resource
{
    public string $model = Author::class;

    public function form(Form $form): Form
    {
        return $form->schema(TextInput::make('name'));
    }
}

final class About extends Page
{
    public function content(): array
    {
        return [Note::make(static fn(Person $person): string => "Hello {$person->name}")];
    }
}
