<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Access;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Columns;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\ToggleFilter;
use Crab\Deck\Table\YesNoFilter;
use Crab\Tide\ModelQuery;
use Demo\Models\Player;
use Demo\Storage;

final class Players extends Resource
{
    public string $model = Player::class;
    public string $group = 'People';
    public string $mark = 'users';

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Image::make('avatar')->label('Picture'),
                Text::make('name')->searchable()->sortable(),
                PlanBadge::make()->sortable(),
                Icon::make('is_verified')->label('Verified')->yesNo(),
                Text::make('games_count')
                    ->label('Games')
                    ->sortable()
                    ->visible(self::seesGames(...)),
                self::storage()
                    ->sortBy('(select coalesce(sum(games.size), 0) from games where games.player_id = players.id)')
                    ->visible(self::seesGames(...)),
                Text::make('seen_at')->label('Last seen')->since()->placeholder('Never')->sortable(),
                Text::make('email')->searchable()->copyable()->toggleable(),
                Text::make('banned_at')
                    ->label('Banned')
                    ->dateTime('j M Y')
                    ->color('red')
                    ->sortable()
                    ->toggleable(),
                Text::make('created_at')->label('Joined')->dateTime('j M Y')->sortable()->toggleable(shown: false),
                Text::make('id')
                    ->label('Number')
                    ->mono()
                    ->sortable()
                    ->searchable(static fn(ModelQuery $players, string $search): ModelQuery => ctype_digit($search)
                        ? $players->where('id', $search)
                        : $players)
                    ->toggleable(shown: false),
            )
            ->filters(
                SelectFilter::make('plan'),
                YesNoFilter::make('banned_at')->label('Banned'),
                YesNoFilter::make('is_verified')->label('Verified'),
                ToggleFilter::make('no_games')
                    ->label('Without games')
                    ->query(static fn(ModelQuery $players): ModelQuery => $players->whereDoesntHave('games'))
                    ->visible(self::seesGames(...)),
            )
            ->defaultSort('seen_at', 'desc')
            ->counted()
            ->empty('No player is like that.');
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Note::make(static fn(Player $player): string => "Banned. {$player->ban_reason}")
                ->color('red')
                ->visible(static fn(Player $player): bool => $player->banned_at !== null),
            Section::make()->schema(
                Columns::make(2)->schema(
                    Text::make('name')->big(),
                    Image::make('avatar')->label('Picture'),
                    PlanBadge::make(),
                    Text::make('email')
                        ->copyable()
                        ->link(static fn(string $value): string => "mailto:{$value}"),
                    Icon::make('is_verified')->label('Verified')->yesNo(),
                    Text::make('website')
                        ->link(static fn(string $value): string => $value)
                        ->placeholder('None given'),
                ),
                Text::make('bio')->placeholder('Nothing written'),
            ),
            Section::make('Library')
                ->columns(3)
                ->schema(
                    Text::make('games_count')
                        ->label('Games')
                        ->visible(self::seesGames(...)),
                    self::storage()
                        ->help('All their games together')
                        ->visible(self::seesGames(...)),
                    Text::make('favourite.title')
                        ->label('Favourite')
                        ->link(static fn(Player $player): string => "/admin/r/games/{$player->favourite_id}")
                        ->visible(self::seesGames(...)),
                ),
            Related::make('games', Games::class)->table(
                static fn(Table $table): Table => $table
                    ->columns(
                        Text::make('title')->searchable()->sortable(),
                        Text::make('system')->badge(['gba' => 'blue', 'psx' => 'amber'])->sortable(),
                        Text::make('size')->fileSize()->sortable(),
                        Text::make('played_at')->label('Last played')->since()->placeholder('Never')->sortable(),
                    )
                    ->defaultSort('title')
                    ->perPage(10),
            ),
            Table::make('Games by system')
                ->rows(static fn(Player $player, Storage $storage): array => $storage->bySystem($player->id))
                ->columns(
                    Text::make('system'),
                    Text::make('games'),
                    Text::make('size')->fileSize(),
                    Text::make('last')->label('Last played')->since()->placeholder('Never'),
                )
                ->empty('This player has no games.')
                ->visible(self::seesGames(...)),
            Related::make('tickets', Tickets::class)->table(
                static fn(Table $table): Table => $table
                    ->columns(
                        Text::make('subject'),
                        Text::make('priority')->badge([2 => 'red'])->sortable(),
                        Icon::make('is_open')->label('Open')->yesNo(),
                        Text::make('created_at')->label('Sent')->since()->sortable(),
                    )
                    ->filters(YesNoFilter::make('is_open')->label('Open'))
                    ->empty('This player never asked for help.'),
            ),
            Section::make('Technical details')
                ->closed()
                ->columns(2)
                ->schema(Text::make('id')->mono(), Code::make('settings')->copyable()),
            Aside::make('Record')->schema(
                Text::make('created_at')->label('Joined')->dateTime('j M Y'),
                Text::make('seen_at')->label('Last seen')->since(),
                Text::make('banned_at')->label('Banned')->placeholder('No'),
                Text::make('tickets_count')
                    ->label('Tickets')
                    ->icon(static fn(int $value): ?string => $value > 2 ? 'warning' : null)
                    ->color(static fn(int $value): ?string => $value > 2 ? 'orange' : null),
            ),
        );
    }

    /**
     * What a player's games take, asked for all the players shown at once.
     */
    private static function storage(): Computed
    {
        return Computed::make('storage', static fn(array $rows, Storage $storage): array => $storage->used(array_column(
            $rows,
            'id',
        )))->fileSize();
    }

    /**
     * Whoever may not see games learns nothing of them here either.
     */
    private static function seesGames(Person $person, Access $access): bool
    {
        return $access->may($person, 'see', new Games(), null);
    }
}
