<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

/**
 * What was answered to a ticket.
 */
final class Reply extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $ticket_id;
    public string $staff;
    public string $body;

    public Ticket $ticket;
}
