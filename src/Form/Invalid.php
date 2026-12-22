<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Contracts\Http\HttpError;

/**
 * A form that was not filled in as it asks.
 *
 * @internal
 */
final class Invalid extends \RuntimeException implements HttpError, HasFields
{
    public int $status {
        get => 422;
    }

    /**
     * @param non-empty-array<string, list<string>> $fields
     */
    public function __construct(
        private readonly array $fields,
    ) {
        $count = count($fields);
        parent::__construct($count === 1 ? 'One field needs another look.' : "{$count} fields need another look.");
    }

    public function fields(): array
    {
        return $this->fields;
    }
}
