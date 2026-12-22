<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Tide\Description;

/**
 * A resource as the panel keeps it: its parts, checked and ready to draw.
 *
 * @internal
 */
final readonly class DescribedResource
{
    /**
     * @param string $name In addresses: "battle-results".
     * @param string $label In the menu: "Battle results".
     * @param string $one What one row is called: "Battle result".
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $one,
        public Resource $resource,
        public Description $model,
        public Infolist $infolist,
        public Form $form,
    ) {}
}
