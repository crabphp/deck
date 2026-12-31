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
        return match ($this) {
            self::Nes => 'NES',
            self::Snes => 'Super Nintendo',
            self::Gb => 'Game Boy',
            self::Gba => 'Game Boy Advance',
            self::N64 => 'Nintendo 64',
            self::Psx => 'PlayStation',
        };
    }
}
