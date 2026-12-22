<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Session\Sessions;
use Crab\Http\Response;

/**
 * Signing out. It ends the session here and not only in the browser, so
 * that a copy of the cookie is worth nothing. Whoever has none is answered alike.
 */
final readonly class SignOut
{
    public function __construct(
        private Sessions $sessions,
    ) {}

    public function handle(Request $request): Response
    {
        $this->sessions->end($request);
        return new Response(204)->withCookie($this->sessions->forgotten($request));
    }
}
