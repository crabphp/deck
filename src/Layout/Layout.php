<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Block;

/**
 * What arranges other blocks and shows no value itself. It stands anywhere:
 * in a form, an infolist or a page.
 */
abstract class Layout extends Block
{
    protected function belongs(): string
    {
        return 'it is a layout, for a form, an infolist or a page.';
    }
}
