<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Access;
use Crab\Deck\Action\Action;
use Crab\Deck\Action\EditAction;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\Radio;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Person;
use Crab\Deck\Report\Chart;
use Crab\Deck\Resource;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\View;
use Crab\Tide\ModelQuery;
use Demo\Actions\BanPlayer;
use Demo\Models\Plan;
use Demo\Models\Player;
use Demo\Spans;
use Demo\Storage;

final class Players extends Resource
{
    public string $model = Player::class;
    public string $group = 'People';
    public string $mark = 'user-group';
    public array $can = ['create', 'edit'];

    /**
     * What a status sorts as: those to look at first.
     */
    private const string STATUS = '(case when players.banned_at is not null then 0 when players.is_verified then 2 else 1 end)';
    private const array STATES = [
        'verified' => ['label' => 'Verified', 'color' => 'gray', 'icon' => 'tick-02'],
        'unverified' => ['label' => 'Unverified', 'color' => 'orange', 'icon' => 'mail-01'],
        'banned' => ['label' => 'Banned', 'color' => 'red', 'icon' => 'user-block-01'],
    ];

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Text::make('name')
                    ->label('Player')
                    ->searchable()
                    ->sortable()
                    ->under(Text::make('email')->searchable())
                    ->picture(self::avatar()),
                PlanBadge::make()->sortable(),
                self::status()->sortBy(self::STATUS),
                Computed::make('last_game', static fn(
                    array $rows,
                    Storage $storage,
                ): array => $storage->last(array_column($rows, 'id')))
                    ->format(static fn(array $value): string => $value['title'])
                    ->tag(static fn(array $value): string => $value['system'])
                    ->placeholder('No games')
                    ->toggleable()
                    ->visible(self::seesGames(...)),
                Text::make('games_count')
                    ->label('Games')
                    ->sortable()
                    ->toggleable()
                    ->visible(self::seesGames(...)),
                self::storage()
                    ->sortBy(Storage::OF_A_PLAYER)
                    ->toggleable()
                    ->visible(self::seesGames(...)),
                Text::make('seen_at')
                    ->label('Last seen')
                    ->since(short: true)
                    ->placeholder('Never')
                    ->sortable()
                    ->toggleable(),
                Text::make('created_at')->label('Joined')->dateTime('j M Y')->sortable()->toggleable(),
                Computed::make('open_tickets', self::openTickets(...))->toggleable(shown: false),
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
                SelectFilter::make('plan')->multiple(),
                SelectFilter::make('status')
                    ->multiple()
                    ->options(array_map(static fn(array $one): string => $one['label'], self::STATES))
                    ->query(self::ofStatus(...)),
                SelectFilter::make('seen')
                    ->label('Last seen')
                    ->multiple()
                    ->options(Spans::OPTIONS)
                    ->query(
                        static fn(ModelQuery $players, array $seen, Spans $spans) => $spans->keep(
                            $players,
                            'seen_at',
                            $seen,
                        ),
                    ),
                SelectFilter::make('storage')
                    ->multiple()
                    ->options(['none' => 'No games', 's' => 'Under 100 MB', 'm' => '100 MB – 1 GB', 'l' => 'Over 1 GB'])
                    ->query(self::ofStorage(...))
                    ->visible(self::seesGames(...)),
            )
            ->views(
                View::make('All players'),
                View::make('Paying')->filter('plan', ['plus', 'pro']),
                View::make('Paying, gone quiet')->filter('plan', ['plus', 'pro'])->filter('seen', ['older', 'never']),
                View::make('Unverified')->filter('status', ['unverified']),
                View::make('Banned')->filter('status', ['banned']),
            )
            ->defaultSort('seen_at', 'desc')
            ->perPage(50)
            ->counted()
            ->summary(static fn(ModelQuery $players, Storage $storage, Person $person, Access $access): array => (
                self::seesGames($person, $access) ? $storage->total($players) : []
            ))
            ->exportable()
            ->actions(EditAction::make()->quiet(), self::ban(), self::unban())
            ->bulkActions(self::ban())
            ->empty('No player is like that.');
    }

    public function form(Form $form): Form
    {
        return $form->schema(
            Section::make('Profile')
                ->text('Name and picture are public. The email is only seen by staff.')
                ->schema(
                    TextInput::make('name')->required()->max(255),
                    TextInput::make('email')->email()->required()->max(255)->unique(),
                    TextInput::make('website')->url()->max(255)->placeholder('https://'),
                    Textarea::make('bio')->max(2_000),
                ),
            Section::make('Plan')
                ->text('A change counts from today.')
                ->schema(
                    Radio::make('plan')
                        ->required()
                        ->default('free')
                        ->cards(['free' => '$0 / month', 'plus' => '$3.99 / month', 'pro' => '$9.99 / month'])
                        ->icons(PlanBadge::ICONS, PlanBadge::COLORS),
                ),
            Section::make('Access')
                ->text('Who may sign in and play.')
                ->schema(
                    Toggle::make('is_verified')->label('Verified')->help('The email address belongs to this player.'),
                ),
        );
    }

    /**
     * What a new player has that nobody fills in.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function saving(array $values, State $state): array
    {
        return $state->isNew() ? [...$values, 'settings' => [], 'token' => bin2hex(random_bytes(32))] : $values;
    }

    public static function ban(): Action
    {
        return Action::make('ban')
            ->mark('user-block-01')
            ->danger()
            ->confirm('Ban this player?', 'They are signed out everywhere and can no longer play.')
            ->schema(TextInput::make('reason')->max(255)->help('Shown to the player when they sign in.'))
            ->visible(static fn(Player $player): bool => $player->banned_at === null)
            ->run(BanPlayer::class)
            ->done('Player banned');
    }

    public static function unban(): Action
    {
        return Action::make('unban')
            ->mark('square-unlock-01')
            ->color('gray')
            ->confirm(static fn(Player $player): string => "Unban {$player->name}?")
            ->visible(static fn(Player $player): bool => $player->banned_at !== null)
            ->run(static fn(Player $player) => $player->save(['banned_at' => null, 'ban_reason' => null]))
            ->done('Player unbanned');
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->picture(self::avatar())
            ->under(Text::make('email')->copyable())
            ->marks(PlanBadge::make(), self::status())
            ->schema(
                Note::make(static fn(Player $player): string => trim("Banned. {$player->ban_reason}"))
                    ->color('red')
                    ->visible(static fn(Player $player): bool => $player->banned_at !== null),
                Section::make()
                    ->facts()
                    ->schema(
                        Text::make('seen_at')->label('Last seen')->since(short: true)->placeholder('Never'),
                        Text::make('created_at')->label('Joined')->dateTime('j M Y'),
                        Text::make('plan')
                            ->label('Pays')
                            ->format(static fn(Plan $value): string => match ($value) {
                                Plan::Free => 'Nothing',
                                Plan::Plus => '$3.99 / mo',
                                Plan::Pro => '$9.99 / mo',
                            }),
                        Text::make('games_count')
                            ->label('Games')
                            ->visible(self::seesGames(...)),
                        self::storage()->visible(self::seesGames(...)),
                        Computed::make('open_tickets', self::openTickets(...)),
                    ),
                Section::make('About')->schema(
                    Text::make('bio')->label('Bio')->placeholder('Nothing written'),
                    Text::make('website')
                        ->link(static fn(string $value): string => $value)
                        ->copyable()
                        ->placeholder('None given'),
                ),
                Section::make('Library')
                    ->text('Last played first.')
                    ->visible(self::seesGames(...))
                    ->schema(
                        Chart::share('Storage by system', static fn(
                            Player $player,
                            Storage $storage,
                        ): array => array_column($storage->bySystem($player->id), 'size', 'system'))
                            ->fileSize()
                            ->visible(static fn(Player $player): bool => $player->games_count > 0),
                        Related::make('games', Games::class)->table(
                            static fn(Table $table): Table => $table
                                ->columns(
                                    Games::cartridge()->searchable()->sortable(),
                                    Text::make('size')->fileSize()->sortable(),
                                    Text::make('played_at')
                                        ->label('Last played')
                                        ->since(short: true)
                                        ->placeholder('Never')
                                        ->sortable(),
                                )
                                ->filters()
                                ->bulkActions()
                                ->headerActions()
                                ->defaultSort('played_at', 'desc')
                                ->perPage(5)
                                ->cards()
                                ->empty('Nothing uploaded yet.'),
                        ),
                    ),
                Related::make('tickets', Tickets::class)->table(
                    static fn(Table $table): Table => $table
                        ->columns(
                            Text::make('subject'),
                            Tickets::priority()->sortable(),
                            Tickets::status(),
                            Text::make('created_at')->label('Sent')->since(short: true)->sortable(),
                        )
                        ->filters()
                        ->bulkActions()
                        ->perPage(5)
                        ->cards()
                        ->empty('This player never asked for help.'),
                ),
                Section::make('Technical details')
                    ->closed()
                    ->columns(2)
                    ->actions(
                        Action::make('forget-settings')
                            ->color('gray')
                            ->mark('refresh')
                            ->confirm('Forget these settings?', 'The player starts with those of a new one.')
                            ->visible(static fn(Player $player): bool => $player->settings !== [])
                            ->run(static fn(Player $player) => $player->save(['settings' => []]))
                            ->done('Settings forgotten'),
                    )
                    ->schema(
                        Text::make('id')->mono(),
                        Text::make('favourite.title')
                            ->label('Favourite')
                            ->link(static fn(Player $player): string => Games::to((int) $player->favourite_id))
                            ->visible(self::seesGames(...)),
                        Code::make('settings')->copyable(),
                    ),
            )
            ->actions(EditAction::make(), self::ban(), self::unban());
    }

    /**
     * Whoever has no picture is shown as one of the others are.
     */
    private static function avatar(): Image
    {
        return Image::make('avatar')->label('Picture')->fallback('/avatars/none.svg');
    }

    /**
     * What state an account is in, which two of its properties say together.
     */
    private static function status(): Computed
    {
        return Computed::make('status', static fn(array $rows): array => array_map(self::stateOf(...), $rows))
            ->format(static fn(string $value): string => self::STATES[$value]['label'])
            ->badge(array_map(static fn(array $one): string => $one['color'], self::STATES))
            ->icon(array_map(static fn(array $one): string => $one['icon'], self::STATES))
            ->iconColor(['verified' => 'green']);
    }

    private static function stateOf(Player $player): string
    {
        return match (true) {
            $player->banned_at !== null => 'banned',
            $player->is_verified => 'verified',
            default => 'unverified',
        };
    }

    /**
     * @param list<string> $status
     */
    private static function ofStatus(ModelQuery $players, array $status): void
    {
        foreach ($status as $one) {
            $players->orWhere(static function (ModelQuery $any) use ($one): void {
                $one === 'banned'
                    ? $any->whereNotNull('banned_at')
                    : $any->whereNull('banned_at')->where('is_verified', $one === 'verified');
            });
        }
    }

    /**
     * @param list<string> $storage
     */
    private static function ofStorage(ModelQuery $players, array $storage, Storage $all): void
    {
        $megabyte = 1_048_576;
        foreach ($storage as $one) {
            [$from, $to] = [
                'none' => [0, 1],
                's' => [1, 100 * $megabyte],
                'm' => [100 * $megabyte, 1_024 * $megabyte],
                'l' => [1_024 * $megabyte, PHP_INT_MAX],
            ][$one];
            $players->orWhereIn('id', $all->between($from, $to));
        }
    }

    /**
     * @param list<Player> $rows
     * @return array<int, int>
     */
    private static function openTickets(array $rows, Storage $storage): array
    {
        return $storage->openTickets(array_column($rows, 'id'));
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
