<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Database\Json;
use Crab\Tide\Count;
use Crab\Tide\HasMany;
use Crab\Tide\Hidden;
use Crab\Tide\Model;

final class Player extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public string $name;
    public string $email;
    public Plan $plan;
    public ?string $avatar;
    public bool $is_verified;
    public int $storage_used;
    public ?string $bio;
    public ?string $website;
    #[Json]
    public array $settings;
    #[Hidden]
    public string $token;
    public ?int $favourite_id;
    public ?\DateTimeImmutable $seen_at;
    public ?\DateTimeImmutable $banned_at;
    public ?string $ban_reason;

    public ?Game $favourite;

    /** @var list<Game> */
    #[HasMany(Game::class)]
    public array $games;

    #[Count('games')]
    public int $games_count;

    /** @var list<Ticket> */
    #[HasMany(Ticket::class)]
    public array $tickets;

    #[Count('tickets')]
    public int $tickets_count;
}
