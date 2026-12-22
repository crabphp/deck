<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

final class Ticket extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $player_id;
    public string $subject;
    public string $body;
    public Priority $priority;
    public bool $is_open;

    public Player $player;
}
