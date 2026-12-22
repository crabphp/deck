<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Deck\File\File;
use Crab\Deck\Input\Input;
use Crab\Tide\Model;

/**
 * A form that was filled in as it asks: what is to be written.
 *
 * @internal
 */
final readonly class Filled
{
    /**
     * @param array<string, mixed> $values By property, as the row holds each: only of the fields that are to be written.
     * @param list<array{Input, mixed, 2?: list<string>}> $later The fields that write something else than a column of the row, with what they hold, and of a repeater the rows that are taken away.
     * @param array<string, File> $files Those that were sent, by their fields' names.
     * @param array<string, mixed> $told Everything written, by field, for whoever is told of it. What is hidden is not in it.
     * @param list<string> $fields Every field of the form, written or not.
     * @param \Closure(): Filled $again Checks it once more, for when the database refuses it all the same.
     * @param \Closure(Model, array<string, string>): void $unchanged Given the row as it is now and which form it is, throws Meanwhile when another changed what this
     *     form changes.
     */
    public function __construct(
        public State $state,
        public array $values,
        public array $later,
        public array $files,
        public array $told,
        public array $fields,
        public \Closure $again,
        public \Closure $unchanged,
    ) {}
}
