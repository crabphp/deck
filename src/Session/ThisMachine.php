<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Http\Request;

/**
 * Whether a request is made by someone at this machine, which is who an
 * application without an Access answers while it is being made.
 *
 * @internal
 */
final class ThisMachine
{
    /**
     * What a proxy adds to a request it passes on. One that came through a
     * proxy here has this machine's address and may have its name, wherever
     * it is from.
     */
    private const string PASSED_ON = '/^(forwarded|x-forwarded(-.*)?|x-real-ip|via)$/iD';

    /**
     * The browser must have asked for this machine by its own name, too: a
     * page of another site can have its name point here, and would otherwise
     * read the panel through the visitor's browser.
     */
    public static function asks(Request $request): bool
    {
        foreach (array_keys($request->getHeaders()) as $header) {
            if (preg_match(self::PASSED_ON, (string) $header) === 1) {
                return false;
            }
        }
        $host = strtolower($request->getUri()->getHost());
        $ip = $request->ip();
        return (
            in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            && ($ip === '::1' || str_starts_with($ip, '127.'))
        );
    }
}
