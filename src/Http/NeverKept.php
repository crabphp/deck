<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Handler;
use Crab\Contracts\Http\Middleware;
use Crab\Contracts\Http\Request;
use Psr\Http\Message\ResponseInterface;

/**
 * Around everything the panel says of the application: no cache keeps it, and no browser guesses what it is.
 */
final readonly class NeverKept implements Middleware
{
    public function handle(Request $request, Handler $next): ResponseInterface
    {
        return $next
            ->handle($request)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
