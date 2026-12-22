<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Deck\Action\Spot;
use Crab\Deck\Given;
use Crab\Deck\Table\Listed;
use Crab\Tide\Model;

/**
 * A form this person may fill in: which it is, and for which row.
 *
 * @internal
 */
final readonly class OpenForm
{
    /**
     * @param Given $given Who fills it in, with the row where it is an action's.
     * @param Listed|null $listed The resource whose form it is; null for that of an action.
     * @param Model|null $row The row it changes; null for a new one, and for the form of an action.
     */
    public function __construct(
        public Form $form,
        public Given $given,
        public Spot $spot,
        public ?Listed $listed,
        public ?Model $row,
    ) {}
}
