<?php

declare(strict_types=1);

namespace Demo;

final class Slug
{
    /**
     * "Rebit 2.0 đã ra mắt!" as "rebit-2-0-da-ra-mat".
     */
    public static function of(?string $title): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $title ?? '');
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) $ascii), '-');
    }
}
