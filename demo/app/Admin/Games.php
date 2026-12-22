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
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\YesNoFilter;
use Demo\Actions\FindBoxart;
use Demo\Models\Game;
use Demo\Models\Player;

final class Games extends Resource
{
    public string $model = Game::class;
    public string $group = 'Library';
    public string $mark = 'game-controller-01';
    public array $can = ['create', 'edit', 'delete'];

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Text::make('title')->searchable()->sortable(),
                Text::make('system')->badge(['gba' => 'blue', 'psx' => 'amber'])->sortable(),
                Text::make('player.name')->label('Player')->searchable()->sortable(),
                Text::make('size')->fileSize()->sortable(),
                Text::make('played_at')->label('Last played')->since()->placeholder('Never')->sortable(),
                Text::make('saves_count')->label('Saves')->sortable()->toggleable(),
                Text::make('created_at')->label('Added')->dateTime('j M Y')->sortable()->toggleable(),
                Text::make('sha1')
                    ->label('SHA-1')
                    ->mono()
                    ->limit(12)
                    ->copyable()
                    ->searchable()
                    ->toggleable(shown: false),
                Image::make('boxart')->toggleable(),
            )
            ->filters(
                SelectFilter::make('system'),
                SelectFilter::make('player.name')
                    ->label('Player')
                    // Several have one name.
                    ->optionLabel(self::player(...), 'name', 'email'),
                YesNoFilter::make('played_at')->label('Played'),
            )
            ->defaultSort('created_at', 'desc')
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

    private static function player(Player $player): string
    {
        return "{$player->name} ({$player->email})";
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make()
                ->columns(2)
                ->schema(
                    Text::make('title')->big(),
                    Text::make('system')->badge(['gba' => 'blue', 'psx' => 'amber']),
                    Text::make('player.name')
                        ->label('Player')
                        ->link(static fn(Game $game): string => Players::to($game->player_id)),
                    Text::make('size')->fileSize(),
                ),
            Section::make('Technical details')
                ->closed()
                ->schema(Text::make('sha1')->label('SHA-1')->mono()->copyable()),
            Related::make('saves', Saves::class),
            Aside::make('Record')->schema(
                Text::make('id')->mono(),
                Text::make('created_at')->label('Added'),
                Text::make('played_at')->label('Last played')->since()->placeholder('Never'),
            ),
        );
    }
}
