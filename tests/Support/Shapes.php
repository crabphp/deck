<?php

declare(strict_types=1);

namespace Crab\Deck\Tests\Support;

use Crab\Deck\Protocol\Protocol;

/**
 * Holds JSON to the protocol's description: says where the first difference
 * is, or null when there is none.
 */
final class Shapes
{
    public static function problem(string $type, mixed $json, string $at = '$'): ?string
    {
        if (preg_match('/^\((.+)\)\[\]$/', $type, $match) === 1) {
            return self::each($match[1], $json, $at, is_array($json) && array_is_list($json));
        }
        $members = explode(' | ', $type);
        if (count($members) > 1) {
            $problems = array_map(static fn(string $member): ?string => self::problem($member, $json, $at), $members);
            return in_array(null, $problems, true) ? null : "{$at} is not {$type}";
        }
        if (str_ends_with($type, '[]')) {
            return self::each(substr($type, 0, -2), $json, $at, is_array($json) && array_is_list($json));
        }
        if (preg_match('/^Record<string, (.+)>$/', $type, $match) === 1) {
            return self::each($match[1], is_object($json) ? (array) $json : null, $at, is_object($json));
        }
        if ($type === 'Block') {
            $is = is_object($json) ? $json->is ?? '' : '';
            $fields = Protocol::blocks()[$is] ?? null;
            return $fields === null ? "{$at} is no block" : self::fields(['is' => 'string', ...$fields], $json, $at);
        }
        if (isset(Protocol::names()[$type])) {
            return self::problem(Protocol::names()[$type][1], $json, $at);
        }
        if (isset(Protocol::shapes()[$type])) {
            return self::fields(Protocol::shapes()[$type][1], $json, $at);
        }
        $fits = match (true) {
            $type === 'string' => is_string($json),
            $type === 'number' => is_int($json) || is_float($json),
            $type === 'boolean' => is_bool($json),
            $type === 'true' => $json === true,
            $type === 'null' => $json === null,
            str_starts_with($type, '"') => $json === trim($type, '"'),
            default => throw new \LogicException("The protocol has no type {$type}."),
        };
        return $fits ? null : "{$at} is not {$type}";
    }

    private static function each(string $type, mixed $json, string $at, bool $fits): ?string
    {
        if (!$fits || !is_array($json)) {
            return "{$at} is not several {$type}";
        }
        foreach ($json as $key => $one) {
            $problem = self::problem($type, $one, "{$at}.{$key}");
            if ($problem !== null) {
                return $problem;
            }
        }
        return null;
    }

    /**
     * @param array<string, string> $fields
     */
    private static function fields(array $fields, mixed $json, string $at): ?string
    {
        if (!is_object($json)) {
            return "{$at} is not an object";
        }
        $has = get_object_vars($json);
        foreach ($fields as $name => $type) {
            $key = rtrim($name, '?');
            if (!array_key_exists($key, $has)) {
                if ($key === $name) {
                    return "{$at}.{$key} is missing";
                }
                continue;
            }
            $problem = self::problem($type, $has[$key], "{$at}.{$key}");
            if ($problem !== null) {
                return $problem;
            }
            unset($has[$key]);
        }
        return $has === [] ? null : "{$at}." . array_key_first($has) . ' is not in the protocol';
    }
}
