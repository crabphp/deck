<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\HasOne;
use Crab\Tide\Model;
use Crab\Tide\Table;

/**
 * A piece of news.
 */
#[Table('news')]
final class Post extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public string $title;
    public string $slug;
    public Kind $kind;
    public string $section;
    public ?string $summary;
    public ?string $body;
    public ?string $author;
    public bool $is_published;
    public ?\DateTimeImmutable $published_at;

    #[HasOne]
    public ?Cover $cover;
}
