<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

final class Game extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $player_id;
    public string $title;
    public string $system;
    public string $sha1;
    public int $size;
    public ?\DateTimeImmutable $played_at;

    public Player $player;
}
