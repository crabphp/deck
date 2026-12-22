<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\BelongsToMany;
use Crab\Tide\Count;
use Crab\Tide\HasMany;
use Crab\Tide\Model;
use Crab\Tide\Table;

/**
 * A game as the catalogue knows it, whoever owns a copy.
 */
#[Table('catalogue')]
final class Entry extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public string $name;
    public string $slug;
    public System $system;
    public ?string $about;
    public ?string $boxart;
    public ?int $player_id;

    public ?Player $player;

    /** @var list<Release> */
    #[HasMany(Release::class)]
    public array $releases;

    #[Count('releases')]
    public int $releases_count;

    /** @var list<Tag> */
    #[BelongsToMany(Tag::class)]
    public array $tags;
}
