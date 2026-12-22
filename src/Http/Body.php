<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Refused;

/**
 * What the browser sent as JSON. Only its form is checked here: what a form or an action has is asked of what is described.
 *
 * @internal
 */
final class Body
{
    /**
     * @param list<string> $names What it may have.
     * @return array<string, mixed>
     */
    public static function of(Request $request, array $names): array
    {
        $sent = $request->getParsedBody();
        if (!is_array($sent)) {
            throw new Refused('What was sent is not JSON.');
        }
        $unknown = array_diff_key($sent, array_flip($names));
        if ($unknown !== []) {
            throw new Refused(Refused::quoted(array_key_first($unknown)) . ' is not expected here.');
        }
        return $sent;
    }

    /**
     * A form's values, by its fields' names.
     *
     * @param array<string, mixed> $sent
     * @return ($needed is true ? array<array-key, mixed> : array<array-key, mixed>|null)
     */
    public static function values(array $sent, bool $needed = true): ?array
    {
        $values = $sent['values'] ?? null;
        if ($values === null && !$needed) {
            return null;
        }
        // A form without fields sends {}, which PHP reads as an empty list.
        if (!is_array($values) || $values !== [] && array_is_list($values)) {
            throw new Refused('"values" takes the fields of the form.');
        }
        return $values;
    }

    /**
     * A list of names.
     *
     * @param array<string, mixed> $sent
     * @return list<string>
     */
    public static function names(array $sent, string $of): array
    {
        $names = $sent[$of] ?? null;
        if (
            !is_array($names)
            || !array_is_list($names)
            || array_filter($names, static fn(mixed $name): bool => !is_string($name)) !== []
        ) {
            throw new Refused("\"{$of}\" takes a list of names.");
        }
        return $names;
    }
}
