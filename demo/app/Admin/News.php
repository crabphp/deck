<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\DateTimePicker;
use Crab\Deck\Input\MarkdownEditor;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Input\Upload;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Tide\ModelQuery;
use Demo\Actions\StoreCover;
use Demo\Models\Kind;
use Demo\Models\Post;
use Demo\Slug;

/**
 * Its form has live fields: a title that writes the slug, a kind that changes
 * the sections there are, and a switch that shows a date and asks for the text.
 */
final class News extends Resource
{
    public string $model = Post::class;
    public string $group = 'Library';
    public string $mark = 'news-01';
    public array $can = ['create', 'edit', 'delete'];

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Text::make('title')->searchable()->sortable()->limit(70),
                Text::make('kind')->badge(['release' => 'green', 'event' => 'blue'])->sortable(),
                Text::make('is_published')
                    ->label('State')
                    ->format(static fn(bool $value, Post $post, Clock $clock): string => match (true) {
                        !$value => 'Draft',
                        $post->published_at > $clock->now() => 'Scheduled',
                        default => 'Published',
                    })
                    ->badge(static fn(bool $value): string => $value ? 'green' : 'gray'),
                Text::make('published_at')->label('Published')->dateTime('j M Y, H:i')->sortable(),
                Text::make('slug')->mono()->toggleable(shown: false),
            )
            ->filters(
                SelectFilter::make('kind'),
                SelectFilter::make('state')
                    ->options(['draft', 'scheduled', 'published'])
                    ->query(static fn(ModelQuery $news, string $state, Clock $clock): ModelQuery => match ($state) {
                        'draft' => $news->where('is_published', false),
                        'scheduled' => $news->where('is_published', true)->where('published_at', '>', $clock->now()),
                        default => $news->where('is_published', true)->where('published_at', '<=', $clock->now()),
                    }),
            )
            ->defaultSort('published_at', 'desc')
            ->perPage(10);
    }

    /**
     * Whoever writes it is its author.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function saving(array $values, State $state, Person $person): array
    {
        return $state->isNew() ? [...$values, 'author' => $person->name] : $values;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make()->schema(
                Image::make('cover.path')
                    ->label('Cover')
                    ->format(
                        static fn(string $value, Storage $storage): string => $storage->disk('public')->url($value),
                    )
                    ->placeholder('No cover'),
                Text::make('title')->big(),
                Text::make('summary')->placeholder('Not written yet'),
                Text::make('body')->label('Text')->markdown()->placeholder('Not written yet'),
            ),
            Aside::make('Publishing')->schema(
                Text::make('kind')->badge(['release' => 'green', 'event' => 'blue']),
                Text::make('section')->format(
                    static fn(string $value, Post $post): string => $post->kind->sections()[$value] ?? $value,
                ),
                Icon::make('is_published')->label('Published')->yesNo(),
                Text::make('published_at')->label('Published on')->placeholder('Not yet'),
                Text::make('author')->placeholder('Unknown'),
                Text::make('slug')->mono()->copyable(),
            ),
        );
    }

    public function form(Form $form): Form
    {
        return $form->schema(
            Section::make('Content')->schema(
                TextInput::make('title')
                    ->required()
                    ->max(255)
                    ->placeholder('What happened')
                    ->live(static fn(State $state) => $state->isNew() && !$state->byHand('slug')
                        ? $state->set('slug', Slug::of($state->title))
                        : null),
                TextInput::make('slug')
                    ->required()
                    ->max(255)
                    ->regex('^[a-z0-9]+(-[a-z0-9]+)*$', 'takes small letters, digits and dashes')
                    ->unique()
                    ->help('The end of its address. In a new post it follows the title until you change it.'),
                Textarea::make('summary')->max(500)->help('A few words for the list of news.'),
                MarkdownEditor::make('body')
                    ->label('Text')
                    ->required(static fn(State $state): bool => $state->is_published),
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
            Aside::make('Cover')->schema(Upload::make('cover')
                ->images()
                ->kinds('image/jpeg', 'image/png', 'image/webp')
                ->max('12 MB')
                ->cut()
                ->place(StoreCover::place(...))
                ->store(StoreCover::class)
                ->current(static fn(Post $post, StoreCover $covers): ?string => $covers->urlOf($post))),
        );
    }
}
