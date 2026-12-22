<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Count;
use Crab\Tide\HasMany;
use Crab\Tide\Model;

final class Game extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $player_id;
    public string $title;
    public System $system;
    public string $sha1;
    public int $size;
    public ?\DateTimeImmutable $played_at;
    public ?string $boxart;

    public Player $player;

    /** @var list<Save> */
    #[HasMany(Save::class)]
    public array $saves;

    #[Count('saves')]
    public int $saves_count;
}
