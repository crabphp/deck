<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Http\Request;
use Crab\Deck\Person;

/**
 * Says who makes a request, or null for nobody.
 *
 * @internal
 */
interface SignedIn
{
    public function person(Request $request): ?Person;
}
