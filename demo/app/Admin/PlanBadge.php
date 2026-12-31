<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Show\Text;

/**
 * A component of the application's own: the plan, with the same icon wherever it is shown.
 */
final class PlanBadge extends Text
{
    public const array ICONS = ['free' => 'square', 'plus' => 'copy-01', 'pro' => 'cards-02'];
    public const array COLORS = ['free' => 'gray', 'plus' => 'blue', 'pro' => 'amber'];

    public static function make(string $name = 'plan'): static
    {
        return parent::make($name)->label('Plan')->icon(self::ICONS)->iconColor(self::COLORS);
    }
}
