<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * The marks an icon can be. The shared look has no drawn icons, so each is
 * a character of its typeface, and the interface knows them all by name.
 */
enum Mark: string
{
    case Yes = 'yes';
    case No = 'no';
    case Info = 'info';
    case Warning = 'warning';
    case Star = 'star';
    case Dot = 'dot';
    case Up = 'up';
    case Down = 'down';

    /**
     * @throws \LogicException for a name that is no mark.
     */
    public static function named(self|string $mark): self
    {
        return $mark instanceof self
            ? $mark
            : self::tryFrom($mark) ?? throw new \LogicException(
                "\"{$mark}\" is not an icon; it is one of " . implode(', ', array_column(self::cases(), 'value')) . '.',
            );
    }
}
