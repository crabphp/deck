<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Columns;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Demo\Models\Player;

final class Players extends Resource
{
    public string $model = Player::class;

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
                Text::make('bio')->limit(160)->placeholder('Nothing written'),
            ),
            Section::make('Library')
                ->columns(4)
                ->schema(
                    Text::make('games_count')->label('Games'),
                    Text::make('storage_used')->fileSize()->help('Of 5 GB'),
                    Text::make('favourite.title')->label('Favourite'),
                    Text::make('tickets_count')
                        ->label('Tickets')
                        ->icon(static fn(int $value): ?string => $value > 2 ? 'warning' : null)
                        ->color(static fn(int $value): ?string => $value > 2 ? 'orange' : null),
                ),
            Section::make('Technical details')
                ->closed()
                ->columns(2)
                ->schema(
                    Text::make('id')->mono(),
                    Text::make('favourite_id')->label('Favourite\'s id')->mono()->tooltip('The game\'s key'),
                    Code::make('settings')->copyable(),
                ),
            Aside::make('Record')->schema(
                Text::make('created_at')->label('Joined')->dateTime('j M Y'),
                Text::make('seen_at')->label('Last seen')->since(),
                Text::make('banned_at')->label('Banned')->placeholder('No'),
            ),
        );
    }
}
