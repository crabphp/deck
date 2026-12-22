<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\YesNoFilter;
use Crab\Tide\ModelQuery;
use Demo\Models\Ticket;

final class Tickets extends Resource
{
    private const array PRIORITIES = [2 => 'red', 1 => 'gray', 0 => 'gray'];

    public string $model = Ticket::class;
    public string $title = 'subject';
    public string $group = 'People';
    public string $mark = 'ticket';

    /**
     * Those that wait for an answer.
     */
    public function badge(ModelQuery $tickets): int
    {
        return $tickets->where('is_open', true)->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Text::make('subject')->searchable()->limit(60),
                Text::make('player.name')->label('Player')->searchable()->sortable(),
                Text::make('priority')->badge(self::PRIORITIES)->sortable(),
                Icon::make('is_open')->label('Open')->yesNo(),
                Text::make('created_at')->label('Sent')->since()->sortable(),
                Text::make('body')->label('What they say')->limit(80)->searchable()->toggleable(shown: false),
            )
            ->filters(YesNoFilter::make('is_open')->label('Open')->default(true), SelectFilter::make('priority'))
            ->defaultSort('created_at', 'desc')
            ->counted()
            ->empty('Nobody waits for an answer.');
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make()->schema(Text::make('body')->label('What they say')),
            Aside::make('Ticket')->schema(
                Text::make('player.name')
                    ->label('From')
                    ->link(static fn(Ticket $ticket): string => "/admin/r/players/{$ticket->player_id}"),
                Text::make('priority')->badge(self::PRIORITIES),
                Icon::make('is_open')->label('Open')->yesNo(),
                Text::make('created_at')->label('Sent'),
                Text::make('id')->mono(),
            ),
        );
    }
}
