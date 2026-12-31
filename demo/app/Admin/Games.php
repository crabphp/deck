<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Contracts\Config\Config;
use Crab\Deck\Action\Action;
use Crab\Deck\Action\DeleteAction;
use Crab\Deck\Action\EditAction;
use Crab\Deck\Action\LinkAction;
use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\View;
use Crab\Tide\ModelQuery;
use Demo\Actions\FindBoxart;
use Demo\Models\Game;
use Demo\Models\Player;
use Demo\Models\System;
use Demo\Spans;
use Demo\Storage;

final class Games extends Resource
{
    public string $model = Game::class;
    public string $group = 'Library';
    public string $mark = 'game-controller-03';
    public array $can = ['create', 'edit', 'delete'];

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                self::cartridge()->searchable()->sortable(),
                Text::make('system')->sortable()->toggleable(),
                Text::make('player.name')->label('Player')->searchable()->sortable(),
                Text::make('size')->fileSize()->sortable(),
                Text::make('created_at')->label('Added')->dateTime('j M Y')->sortable()->toggleable(),
                Text::make('played_at')->label('Last played')->since(short: true)->placeholder('Never')->sortable(),
                Text::make('saves_count')->label('Saves')->sortable()->toggleable(shown: false),
                Text::make('sha1')
                    ->label('SHA-1')
                    ->mono()
                    ->limit(12)
                    ->copyable()
                    ->searchable()
                    ->toggleable(shown: false),
                Image::make('boxart')->toggleable(shown: false),
            )
            ->filters(
                SelectFilter::make('system')->multiple(),
                SelectFilter::make('player.name')
                    ->label('Player')
                    // Several have one name.
                    ->optionLabel(self::player(...), 'name', 'email'),
                SelectFilter::make('played')
                    ->label('Last played')
                    ->multiple()
                    ->options(Spans::OPTIONS)
                    ->query(
                        static fn(ModelQuery $games, array $played, Spans $spans) => $spans->keep(
                            $games,
                            'played_at',
                            $played,
                        ),
                    ),
                SelectFilter::make('size')
                    ->options(['s' => 'Under 1 MB', 'm' => '1–100 MB', 'l' => 'Over 100 MB'])
                    ->query(static fn(ModelQuery $games, string $size): ModelQuery => match ($size) {
                        's' => $games->where('size', '<', 1_048_576),
                        'm' => $games->where('size', '>=', 1_048_576)->where('size', '<', 104_857_600),
                        default => $games->where('size', '>=', 104_857_600),
                    }),
            )
            ->views(
                View::make('All games'),
                View::make('Large, not played lately')
                    ->filter('size', 'l')
                    ->filter('played', ['older', 'never'])
                    ->sort('size', 'desc'),
                View::make('Never played')->filter('played', ['never']),
            )
            ->defaultSort('played_at', 'desc')
            ->perPage(50)
            ->counted()
            ->summary(static fn(ModelQuery $games): array => ['stored' => Storage::written((int) $games->sum('size'))])
            ->exportable()
            ->actions(
                LinkAction::make('download')
                    ->mark('download-04')
                    ->quiet()
                    ->url(
                        static fn(Game $game, Config $config): string => "{$config->get(
                            'app.url',
                        )}/games/{$game->id}/download",
                    )
                    ->newTab()
                    // A game never played was never sent whole.
                    ->enabled(static fn(Game $game): bool => $game->played_at !== null),
                EditAction::make()->quiet(),
            )
            ->bulkActions(
                Action::make('find-boxart')->mark('search-01')->queued(tries: 3)->run(FindBoxart::class),
                DeleteAction::make(),
            )
            ->empty('No games yet.');
    }

    public function form(Form $form): Form
    {
        return $form->schema(Section::make()->schema(
            TextInput::make('title')->required()->max(255),
            Select::make('system')->required()->placeholder('Choose one'),
            // Several have one name.
            Select::make('player.name')
                ->optionLabel(self::player(...), 'name', 'email')
                ->required()
                ->placeholder('Whose is it?'),
            TextInput::make('sha1')
                ->label('SHA-1')
                ->required()
                ->regex('^[0-9a-f]{40}$', 'must be 40 letters a to f and digits'),
            TextInput::make('size')->label('Size in bytes')->required()->min(1),
        ));
    }

    /**
     * The list with the games of one system alone, by its name.
     */
    public static function address(string $system): string
    {
        $one = array_find(System::cases(), static fn(System $case): bool => $case->label() === $system);
        return '/r/games' . ($one === null ? '' : "?filter[system]={$one->value}");
    }

    /**
     * A game with its cover, or with one that is made up of its title.
     */
    public static function cartridge(): Text
    {
        return Text::make('title')->under('system')->picture(self::cover());
    }

    private static function cover(): Image
    {
        return Image::make('boxart')
            ->label('Cover')
            ->fallback(static fn(Game $game): string => '/covers/' . (crc32($game->title) % 24) . '.svg');
    }

    private static function player(Player $player): string
    {
        return "{$player->name} ({$player->email})";
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->picture(self::cover())
            ->under(Text::make('system'))
            ->schema(
                Section::make()
                    ->facts()
                    ->schema(
                        Text::make('played_at')->label('Last played')->since(short: true)->placeholder('Never'),
                        Text::make('created_at')->label('Added')->dateTime('j M Y'),
                        Text::make('size')->fileSize(),
                    ),
                Section::make('Belongs to')->schema(Text::make('player.name')
                    ->label('Player')
                    ->link(static fn(Game $game): string => Players::to($game->player_id)), Text::make('player.email')->label('Email')->copyable()),
                Related::make('saves', Saves::class),
                Related::make('others', self::class)
                    ->label('Others who have it')
                    ->more(
                        static fn(Game $game): string => '/r/games?'
                        . http_build_query(['q' => $game->title], encoding_type: PHP_QUERY_RFC3986),
                        'Show in list',
                    )
                    ->query(static fn(ModelQuery $games, Game $game): ModelQuery => $games->where(
                        'title',
                        $game->title,
                    )->where('id', '!=', $game->id))
                    ->table(
                        static fn(Table $table): Table => $table
                            ->columns(
                                Text::make('player.name')
                                    ->label('Player')
                                    ->picture(Image::make('player.avatar')->fallback('/avatars/none.svg')),
                                Text::make('played_at')->label('Last played')->since(short: true)->placeholder('Never'),
                            )
                            ->filters()
                            ->actions()
                            ->bulkActions()
                            ->headerActions()
                            ->rowLink(static fn(Game $game): string => Players::to($game->player_id))
                            ->perPage(6)
                            ->cards()
                            ->empty('Nobody else has it.'),
                    ),
                Section::make('Technical details')
                    ->closed()
                    ->columns(2)
                    ->schema(Text::make('id')->mono(), Text::make('sha1')->label('SHA-1')->mono()->copyable()),
            );
    }
}
