<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Form\Filled;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\Saver;
use Crab\Deck\Table\Listed;

/**
 * What Deck's own actions work with.
 *
 * @internal
 */
final readonly class Doing
{
    /**
     * @param Filled|null $filled What the action's own form holds, if it has one.
     * @param Form $form The resource's form, which knows what files a row has.
     */
    public function __construct(
        public Saver $saver,
        public Listed $listed,
        public ?Filled $filled,
        public Form $form,
    ) {}
}
