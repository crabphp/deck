<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Resource;
use Demo\Models\Save;

/**
 * Nothing is said but the model and where it stands in the menu, so all of it is made from that.
 */
final class Saves extends Resource
{
    public string $model = Save::class;
    public string $group = 'Library';
    public string $mark = 'floppy-disk';
}
