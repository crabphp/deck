<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Person;

final class Welcome extends Page
{
    public string $mark = 'home-01';

    public function content(): array
    {
        return [
            Note::make(static fn(Person $person): string => "Hello, {$person->name}.")->color('blue'),
            Section::make('What there is to try')->schema(
                Note::make(
                    'Players: search, sort by any head, filter, and open one. Player 1 has the longest page, and player 3 is banned. Ban one with a reason: a player on Pro is not banned without.',
                ),
                Note::make('Tickets: reply to one, close several at once, open one again.'),
                Note::make(
                    'Games: choose some and find their boxart, which goes on while you do something else. One in seven has none.',
                )->visible(self::isAdmin(...)),
                Note::make(
                    'Catalogue: a game with its releases, its box and its tags in one form. Two releases cannot have one SHA-1.',
                )->visible(self::isAdmin(...)),
                Note::make(
                    'News: the title writes the slug, the kind changes the sections, and what is published needs a text and a date.',
                )->visible(self::isAdmin(...)),
                Note::make('Saves: nothing is said in PHP but the model.')->visible(self::isAdmin(...)),
            ),
        ];
    }

    private static function isAdmin(Person $person): bool
    {
        return $person->id === 'admin';
    }
}
