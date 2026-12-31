<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Action\Action;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Section;
use Crab\Deck\Report\Message;
use Crab\Deck\Report\Talk;
use Crab\Deck\Resource;
use Crab\Deck\Show\Image;
use Crab\Deck\Show\Text;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\View;
use Crab\Deck\Table\YesNoFilter;
use Crab\Tide\ModelQuery;
use Demo\Actions\ReplyToTicket;
use Demo\Models\Priority;
use Demo\Models\Reply;
use Demo\Models\Ticket;
use Demo\Spans;

final class Tickets extends Resource
{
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
                Text::make('subject')
                    ->searchable()
                    ->under(Text::make('body')->label('Message')->limit(120)->searchable())
                    ->picture(self::face()),
                Text::make('player.name')->label('Player')->searchable()->sortable()->toggleable(),
                PlanBadge::make('player.plan')->toggleable(),
                self::priority()->sortable(),
                self::status()->toggleable(),
                Text::make('replies_count')->label('Replies')->sortable()->toggleable(),
                Text::make('created_at')->label('Sent')->since(short: true)->sortable(),
                Text::make('id')->label('Number')->mono()->toggleable(shown: false),
            )
            ->filters(
                SelectFilter::make('status')
                    ->options(['open' => 'Open', 'closed' => 'Closed'])
                    ->default('open')
                    ->query(
                        static fn(ModelQuery $tickets, string $status): ModelQuery => $tickets->where(
                            'is_open',
                            $status === 'open',
                        ),
                    ),
                SelectFilter::make('priority')->multiple(),
                YesNoFilter::make('answered')->query(static fn(
                    ModelQuery $tickets,
                    bool $answered,
                ): ModelQuery => $answered ? $tickets->whereHas('replies') : $tickets->whereDoesntHave('replies')),
                SelectFilter::make('sent')
                    ->multiple()
                    ->options(array_diff_key(Spans::OPTIONS, ['never' => true]))
                    ->query(
                        static fn(ModelQuery $tickets, array $sent, Spans $spans) => $spans->keep(
                            $tickets,
                            'created_at',
                            $sent,
                        ),
                    ),
            )
            ->views(
                View::make('Open'),
                View::make('High, no reply')
                    ->filter('priority', [Priority::High])
                    ->filter('answered', false)
                    ->sort('created_at'),
                View::make('Closed')->filter('status', 'closed'),
                View::make('All tickets')->filter('status', null),
            )
            ->defaultSort('created_at', 'desc')
            ->perPage(50)
            ->counted()
            ->summary(static fn(ModelQuery $tickets): array => [
                'without a reply' => $tickets->where('is_open', true)->whereDoesntHave('replies')->count(),
            ])
            ->exportable()
            ->actions(self::reply()->quiet(), self::close()->quiet(), self::reopen()->quiet())
            ->bulkActions(self::close())
            ->empty('Nobody waits for an answer.');
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->marks(self::status(), self::priority(), Text::make('created_at')->since(short: true))
            ->schema(
                Section::make()
                    ->facts()
                    ->schema(
                        Text::make('player.name')
                            ->label('From')
                            ->link(static fn(Ticket $ticket): string => Players::to($ticket->player_id)),
                        PlanBadge::make('player.plan'),
                        Text::make('replies_count')->label('Replies'),
                    ),
                Talk::make('Conversation', static fn(Ticket $ticket): array => [
                    Message::make($ticket->player->name, $ticket->body, $ticket->created_at)->picture(
                        $ticket->player->avatar ?? '/avatars/none.svg',
                    ),
                    ...array_map(static fn(Reply $reply): Message => Message::make(
                        $reply->staff,
                        $reply->body,
                        $reply->created_at,
                    )->ours(), $ticket->related('replies')->orderBy('id')->get()),
                ]),
            )
            ->actions(self::reply()->open(), self::close(), self::reopen());
    }

    public static function status(): Text
    {
        return Text::make('is_open')
            ->label('Status')
            ->format(static fn(bool $value): string => $value ? 'Open' : 'Closed')
            ->icon([1 => 'inbox-check', 0 => 'square-lock-01'])
            ->iconColor([1 => 'green', 0 => 'gray']);
    }

    public static function priority(): Text
    {
        return Text::make('priority')->badge([2 => 'red'])->icon([2 => 'alert-02']);
    }

    private static function face(): Image
    {
        return Image::make('player.avatar')->label('Picture')->fallback('/avatars/none.svg');
    }

    public static function reply(): Action
    {
        return Action::make('reply')
            ->mark('mail-reply-01')
            ->schema(
                Textarea::make('body')->label('Reply')->placeholder('Write a reply')->required()->max(10_000),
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
            ->color('gray')
            ->visible(static fn(Ticket $ticket): bool => !$ticket->is_open)
            ->run(static fn(Ticket $ticket) => $ticket->save(['is_open' => true]))
            ->done('Ticket is open again');
    }
}
