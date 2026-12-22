<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * Addresses that may come from a row, and so from anyone. One a browser
 * would run, such as "javascript:", is never sent.
 *
 * @internal
 */
final class Address
{
    public static function ofLink(string $address): ?string
    {
        return self::ofScheme($address, ['http', 'https', 'mailto', 'tel']);
    }

    public static function ofImage(string $address): ?string
    {
        return self::ofScheme($address, ['http', 'https']);
    }

    /**
     * @param list<string> $schemes
     */
    private static function ofScheme(string $address, array $schemes): ?string
    {
        $address = trim($address);
        // Browsers drop these characters before they read the scheme: "java\nscript:".
        $read = (string) preg_replace('/[\x00-\x20]+/', '', $address);
        if (
            preg_match('/^([a-z][a-z0-9+.-]*):/i', $read, $match) === 1
            && !in_array(strtolower($match[1]), $schemes, true)
        ) {
            return null;
        }
        return $read === '' ? null : $address;
    }
}
