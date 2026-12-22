<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Action\Action;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Note;
use Crab\Deck\Layout\Section;
use Crab\Deck\Resource;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\YesNoFilter;
use Crab\Tide\ModelQuery;
use Demo\Actions\ReplyToTicket;
use Demo\Models\Ticket;

final class Tickets extends Resource
{
    private const array PRIORITIES = [2 => 'red', 1 => 'gray', 0 => 'gray'];

    public string $model = Ticket::class;
    public string $title = 'subject';
    public string $group = 'People';
    public string $mark = 'ticket-01';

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
            ->actions(self::reply()->quiet(), self::close()->quiet(), self::reopen()->quiet())
            ->bulkActions(self::close())
            ->empty('Nobody waits for an answer.');
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make()->schema(Text::make('body')->label('What they say')),
            Table::make('Replies')
                ->rows(static fn(Ticket $ticket): array => $ticket->related('replies')->orderBy('id')->get())
                ->columns(
                    Text::make('staff')->label('From'),
                    Text::make('body')->label('What we said'),
                    Text::make('created_at')->label('Sent')->since(),
                )
                ->empty('Nobody has replied yet.'),
            Aside::make('Ticket')->schema(
                Text::make('player.name')
                    ->label('From')
                    ->link(static fn(Ticket $ticket): string => Players::to($ticket->player_id)),
                Text::make('priority')->badge(self::PRIORITIES),
                Icon::make('is_open')->label('Open')->yesNo(),
                Text::make('created_at')->label('Sent'),
                Text::make('id')->mono(),
            ),
        )->actions(self::reply(), self::close(), self::reopen());
    }

    public static function reply(): Action
    {
        return Action::make('reply')
            ->mark('mail-reply-01')
            ->schema(
                Note::make(static fn(Ticket $ticket): string => $ticket->body),
                Textarea::make('body')->label('Reply')->required()->max(10_000),
                Toggle::make('close')->label('Close the ticket'),
            )
            ->visible(static fn(Ticket $ticket): bool => $ticket->is_open)
            ->run(ReplyToTicket::class)
            ->done('Reply sent');
    }

    public static function close(): Action
    {
        return Action::make('close')
            ->mark('square-lock-01')
            ->color('gray')
            ->confirm('Close this ticket?')
            ->visible(static fn(Ticket $ticket): bool => $ticket->is_open)
            ->run(static fn(Ticket $ticket) => $ticket->save(['is_open' => false]))
            ->done('Ticket closed');
    }

    public static function reopen(): Action
    {
        return Action::make('reopen')
            ->mark('square-unlock-01')
            ->visible(static fn(Ticket $ticket): bool => !$ticket->is_open)
            ->run(static fn(Ticket $ticket) => $ticket->save(['is_open' => true]))
            ->done('Ticket is open again');
    }
}
