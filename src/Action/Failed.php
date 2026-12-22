<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Http\HttpError;
use Crab\Deck\Form\HasFields;

/**
 * Thrown by an action, or by what saves a row, when it cannot be done, with
 * words for whoever asked:
 *
 *     throw new Failed('This player has no save to read.');
 *     throw Failed::under('reason', 'Say why, as this player is on the Pro plan.');
 *
 * Of several rows it is said of the one it was thrown for, and the others go on.
 */
final class Failed extends \RuntimeException implements HttpError, HasFields
{
    public int $status {
        get => 422;
    }

    /**
     * @var array<string, list<string>>
     */
    private array $fields = [];

    /**
     * Something wrong with a field of the form.
     */
    public static function under(string $field, string $message): self
    {
        $failed = new self($message);
        $failed->fields = [$field => [$message]];
        return $failed;
    }

    public function fields(): array
    {
        return $this->fields;
    }
}
