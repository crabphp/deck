<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\YesNoFilter;
use Demo\Models\Game;

final class Games extends Resource
{
    public string $model = Game::class;
    public string $group = 'Library';
    public string $mark = 'gamepad';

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
            )
            ->filters(SelectFilter::make('system'), YesNoFilter::make('played_at')->label('Played'))
            ->defaultSort('created_at', 'desc')
            ->empty('No games yet.');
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
                        ->link(static fn(Game $game): string => "/admin/r/players/{$game->player_id}"),
                    Text::make('size')->fileSize(),
                ),
            Section::make('Technical details')
                ->closed()
                ->schema(Text::make('sha1')->label('SHA-1')->mono()->copyable()),
            // Every one is of this game, so that column would say one thing in each row.
            Related::make('saves', Saves::class)->table(
                static fn(Table $table): Table => $table
                    ->columns(
                        Text::make('player.name')->label('Player')->searchable()->sortable(),
                        Text::make('note'),
                        Text::make('slot')->sortable(),
                        Text::make('kind')->badge(),
                        Text::make('created_at')->label('Made')->since()->sortable(),
                    )
                    ->defaultSort('created_at', 'desc')
                    ->perPage(10),
            ),
            Aside::make('Record')->schema(
                Text::make('id')->mono(),
                Text::make('created_at')->label('Added'),
                Text::make('played_at')->label('Last played')->since()->placeholder('Never'),
            ),
        );
    }
}
