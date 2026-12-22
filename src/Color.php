<?php

declare(strict_types=1);

namespace Crab\Deck;

/**
 * The colours a value can have. They are the shared look's own, each set
 * for a light and a dark page, so there are these and no others.
 */
enum Color: string
{
    case Gray = 'gray';
    case Amber = 'amber';
    case Green = 'green';
    case Orange = 'orange';
    case Red = 'red';
    case Blue = 'blue';

    /**
     * @throws \LogicException for a name that is no colour.
     */
    public static function named(self|string $color): self
    {
        return $color instanceof self
            ? $color
            : self::tryFrom($color) ?? throw new \LogicException(
                "\"{$color}\" is not a colour; it is one of "
                . implode(', ', array_column(self::cases(), 'value'))
                . '.',
            );
    }
}
