<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

/**
 * One version of a game in the catalogue, known by its file's SHA-1.
 */
final class Release extends Model
{
    public int $id;
    public int $entry_id;
    public string $version;
    public string $sha1;
    public ?\DateTimeImmutable $released_on;

    public Entry $entry;
}
