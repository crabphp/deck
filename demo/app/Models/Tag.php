<?php

declare(strict_types=1);

namespace Demo\Models;

use Crab\Tide\Model;

final class Tag extends Model
{
    public int $id;
    public string $name;
}
