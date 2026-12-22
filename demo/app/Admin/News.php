<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Contracts\Clock\Clock;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Input\DateTimePicker;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Demo\Models\Kind;
use Demo\Models\Post;
use Demo\Slug;

/**
 * The trial of live fields: a title that writes the slug, a kind that
 * changes the sections there are, and a switch that shows a date.
 */
final class News extends Resource
{
    public string $model = Post::class;
    public array $can = ['create'];

    public function form(Form $form): Form
    {
        return $form->schema(
            Note::make('This form is a trial. What you write is not saved.'),
            Section::make('Content')->schema(
                TextInput::make('title')
                    ->required()
                    ->placeholder('What happened')
                    ->live(static fn(State $state) => $state->byHand('slug')
                        ? null
                        : $state->set('slug', Slug::of($state->title))),
                TextInput::make('slug')
                    ->required()
                    ->help('The end of its address. It follows the title until you change it.'),
                Textarea::make('summary')->required(static fn(State $state): bool => $state->is_published),
            ),
            Section::make('Where it goes')
                ->columns(2)
                ->schema(
                    Select::make('kind')->required()->placeholder('Choose one')->live(),
                    Select::make('section')
                        ->required()
                        ->placeholder('Choose one')
                        ->options(
                            static fn(State $state): array => Kind::tryFrom((string) $state->kind)?->sections() ?? [],
                        )
                        ->visible(static fn(State $state): bool => $state->kind !== null),
                ),
            Aside::make('Publishing')->schema(
                Toggle::make('is_published')->label('Published')->live(),
                DateTimePicker::make('published_at')
                    ->label('Published on')
                    ->default(static fn(Clock $clock): \DateTimeImmutable => $clock->now())
                    ->required(static fn(State $state): bool => $state->is_published)
                    ->visible(static fn(State $state): bool => $state->is_published),
            ),
        );
    }
}
