<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\File\Files;
use Crab\Deck\Given;
use Crab\Tide\Model;

/**
 * What a field may ask as its value is checked.
 *
 * @internal
 */
final readonly class Checking
{
    /**
     * @param Given $given With the form's State.
     * @param Model|null $row The row that is changed; null for a new one, and in the form of an action.
     * @param string $form Which form it is, for the files that were sent for it.
     * @param list<int|string> $besides In a repeater, the keys of the rows that will hold something else, or be gone.
     * @param array<string, list<string>> $gone By repeater, the keys of the rows that are taken away.
     */
    public function __construct(
        public Given $given,
        public ?Model $row,
        public Files $files,
        public string $form,
        public array $besides = [],
        public array $gone = [],
    ) {}
}
