<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Person;

final class Welcome extends Page
{
    public function content(): array
    {
        return [
            Section::make('What there is to try')
                ->columns(2)
                ->schema(
                    Note::make(
                        'Players: open one by its key, such as 1. Its page shows each block that lays out or shows a value.',
                    ),
                    Note::make('News: a new post is the trial of live fields. Nothing is saved.'),
                ),
            Section::make('What is not here yet')
                ->closed()
                ->schema(Note::make(
                    'Signing in, lists and related lists are step 1. Saving and actions are step 2.',
                )->color('gray')),
            Note::make(static fn(Person $person): string => "Signed in as: {$person->name}, at this machine.")->color(
                'blue',
            ),
        ];
    }
}
