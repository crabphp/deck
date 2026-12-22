<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Contracts\Http\HttpError;

/**
 * What a browser sent that this form does not have, or that a field does
 * not take. The interface never sends it, so it is answered, not explained.
 */
final class Refused extends \RuntimeException implements HttpError
{
    public int $status {
        get => 422;
    }
}
