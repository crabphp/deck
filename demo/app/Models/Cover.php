<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

/**
 * The picture of a piece of news, which has a row of its own.
 */
final class Cover extends Model
{
    public int $id;
    public ?\DateTimeImmutable $created_at = null;
    public int $post_id;
    public string $path;
    public string $name;
    public int $size;

    public Post $post;
}
