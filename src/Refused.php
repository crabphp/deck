<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Http\HttpError;

/**
 * What a browser sent that is not described for this person: a field, a sort,
 * a filter, a place in a list. The interface never sends it, so it is answered, not explained.
 */
final class Refused extends \RuntimeException implements HttpError
{
    public int $status {
        get => 422;
    }

    /**
     * A name as it was sent, short enough to repeat.
     *
     * @internal
     */
    public static function quoted(mixed $name): string
    {
        return is_scalar($name) ? '"' . mb_strimwidth(mb_scrub((string) $name), 0, 60, '…') . '"' : 'of that name';
    }
}
