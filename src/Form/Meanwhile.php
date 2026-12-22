<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Contracts\Http\HttpError;

/**
 * Someone else changed a field that this form changes too, since it was opened. Nothing is written: whoever sent it is
 * told what is there now, and sends it again if theirs is to stand.
 *
 * @internal
 */
final class Meanwhile extends \RuntimeException implements HttpError, HasFields
{
    public int $status {
        get => 409;
    }

    /**
     * @param non-empty-array<string, list<string>> $fields What is said at each field.
     * @param array{values: object, files?: object, options?: object} $now What the fields hold, as a form that is opened
     *     now would.
     */
    public function __construct(
        private readonly array $fields,
        public readonly array $now,
    ) {
        parent::__construct(
            'Not saved: someone else changed the same meanwhile. Look at what is marked. Saving again writes yours over it.',
        );
    }

    public function fields(): array
    {
        return $this->fields;
    }
}
