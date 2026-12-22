<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Database\Json;
use Crab\Tide\Hidden;
use Crab\Tide\Model;

/**
 * Where a player left a game.
 */
final class Save extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $game_id;
    public int $player_id;
    public ?string $note;
    public int $slot;
    public SaveKind $kind;
    public bool $is_favourite;
    #[Json]
    public array $state;
    #[Hidden]
    public string $path;

    public Game $game;
    public Player $player;
}
