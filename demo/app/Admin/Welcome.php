<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Person;

final class Welcome extends Page
{
    public string $mark = 'home';

    public function content(): array
    {
        return [
            Note::make(static fn(Person $person): string => "Hello, {$person->name}.")->color('blue'),
            Section::make('What there is to try')->schema(
                Note::make(
                    'Players: search, sort by any head, filter, and open one. Player 1 has games and tickets on their page, and player 3 is banned.',
                ),
                Note::make('Tickets: those that are open are shown first. Take the filter off to see all.'),
                Note::make('Games and Saves: 10,000 and 5,000 rows. Saves says nothing in PHP but its model.')->visible(
                    static fn(Person $person): bool => $person->id === 'admin',
                ),
                Note::make('News: a new post is the trial of live fields. Nothing is saved yet.')->visible(
                    static fn(Person $person): bool => $person->id === 'admin',
                ),
            ),
            Section::make('What is not here yet')
                ->closed()
                ->schema(Note::make('Changing anything: actions, saving and deleting are the next step.')->color(
                    'gray',
                )),
        ];
    }
}
