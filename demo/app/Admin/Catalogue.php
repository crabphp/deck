<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Contracts\Storage\Storage;
use Crab\Deck\Action\DeleteAction;
use Crab\Deck\Action\EditAction;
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
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Demo\Models\Entry;
use Demo\Slug;

/**
 * Games with their releases, which are written in the same form.
 */
final class Catalogue extends Resource
{
    public string $model = Entry::class;
    public string $group = 'Library';
    public string $mark = 'package';
    public array $can = ['create', 'edit', 'delete'];

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Image::make('boxart')->format(self::url(...)),
                Text::make('name')->searchable()->sortable(),
                Text::make('system')->badge()->sortable(),
                Text::make('releases_count')->label('Releases')->sortable(),
                Text::make('player.name')->label('Found by')->placeholder('Nobody'),
                Text::make('slug')->mono()->toggleable(shown: false),
            )
            ->filters(SelectFilter::make('system'))
            ->defaultSort('name')
            ->actions(EditAction::make()->quiet(), DeleteAction::make()->quiet())
            ->bulkActions(DeleteAction::make());
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make()->schema(
                Image::make('boxart')
                    ->format(self::url(...))
                    ->placeholder('No boxart'),
                Text::make('system')->badge(),
                Text::make('about')->markdown()->placeholder('Nothing written'),
            ),
            Table::make('Releases')
                ->rows(static fn(Entry $entry): array => $entry->related('releases')->orderBy('id')->get())
                ->columns(
                    Text::make('version'),
                    Text::make('released_on')->label('Released')->dateTime('j M Y')->placeholder('Not known'),
                    Text::make('sha1')->label('SHA-1')->mono()->copyable(),
                ),
            Aside::make('Record')->schema(
                Text::make('player.name')
                    ->label('Found by')
                    ->link(static fn(Entry $entry): string => Players::to((int) $entry->player_id))
                    ->placeholder('Nobody'),
                Text::make('slug')->mono()->copyable(),
                Text::make('created_at')->label('Added')->since(),
            ),
        );
    }

    public function form(Form $form): Form
    {
        return $form->schema(
            Section::make()->schema(
                TextInput::make('name')
                    ->required()
                    ->max(255)
                    ->live(static fn(State $state) => $state->isNew() && !$state->byHand('slug')
                        ? $state->set('slug', Slug::of($state->name))
                        : null),
                TextInput::make('slug')
                    ->required()
                    ->max(255)
                    ->regex('^[a-z0-9]+(-[a-z0-9]+)*$', 'takes small letters, digits and dashes')
                    ->unique(),
                Radio::make('system')->inline()->required(),
                MarkdownEditor::make('about')->max(20_000)->placeholder('What kind of game it is'),
            ),
            Section::make('Releases')
                ->text('One for each version that was sold. Two cannot have one SHA-1.')
                ->schema(
                    Repeater::make('releases')
                        ->schema(
                            TextInput::make('version')->required()->max(40)->placeholder('1.0'),
                            TextInput::make('sha1')
                                ->label('SHA-1')
                                ->required()
                                ->clean(static fn(string $value): string => strtolower($value))
                                ->regex('^[0-9a-f]{40}$', 'must be 40 letters a to f and digits')
                                ->unique(),
                            DatePicker::make('released_on')->label('Released'),
                        )
                        ->columns(3)
                        ->min(1),
                ),
            Aside::make('Box')->schema(
                Upload::make('boxart')
                    ->images()
                    ->cut(3, 4)
                    ->max('5 MB')
                    ->disk('public')
                    ->folder('boxarts'),
            ),
            Aside::make('More')->schema(
                Select::make('tags.name'),
                Select::make('player.email')->label('Found by')->placeholder('Nobody'),
            ),
        );
    }

    private static function url(string $value, Storage $storage): string
    {
        return $storage->disk('public')->url($value);
    }
}
