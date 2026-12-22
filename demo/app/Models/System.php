<?php

declare(strict_types=1);

namespace Demo\Models;

/**
 * What a game was made for.
 */
enum System: string
{
    case Nes = 'nes';
    case Snes = 'snes';
    case Gb = 'gb';
    case Gba = 'gba';
    case N64 = 'n64';
    case Psx = 'psx';

    public function label(): string
    {
        return $this === self::Psx ? 'PlayStation' : strtoupper($this->value);
    }
}
