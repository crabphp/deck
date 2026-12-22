<?php

declare(strict_types=1);

namespace Demo\Actions;

use Crab\Deck\Person;
use Crab\Validation\Data;
use Demo\Models\Reply;
use Demo\Models\Ticket;

final readonly class ReplyToTicket
{
    public function handle(Ticket $ticket, Data $data, Person $person): void
    {
        new Reply()->save(['ticket_id' => $ticket->id, 'staff' => $person->name, 'body' => trim($data->body)]);
        if ($data->close) {
            $ticket->save(['is_open' => false]);
        }
    }
}
