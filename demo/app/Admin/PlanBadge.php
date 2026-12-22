<?php

declare(strict_types=1);

namespace Demo\Admin;

use Crab\Deck\Show\Text;

/**
 * A component of the application's own: the plan, coloured the same wherever it is shown.
 */
final class PlanBadge extends Text
{
    public static function make(string $name = 'plan'): static
    {
        return parent::make($name)->badge(['pro' => 'amber', 'plus' => 'blue']);
    }
}
