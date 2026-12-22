<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * The marks an icon can be, in a row and in the menu. The interface draws
 * each itself and knows them all by name. Those that say what can be done are
 * Sign's, and either may stand where the other does.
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
    case Home = 'home';
    case Users = 'users';
    case Gamepad = 'gamepad';
    case Ticket = 'ticket';
    case News = 'news';
    case Chart = 'chart';
    case Disk = 'disk';
    case Chat = 'chat';
    case Flag = 'flag';
    case Trophy = 'trophy';
    case Box = 'box';
    case Trash = 'trash';

    /**
     * A mark or a sign by its name.
     *
     * @throws \LogicException for a name that is neither.
     */
    public static function named(self|Sign|string $mark): self|Sign
    {
        return is_string($mark)
            ? self::tryFrom($mark)
            ?? Sign::tryFrom($mark)
            ?? throw new \LogicException(
                "\"{$mark}\" is not an icon; it is one of " . implode(', ', self::names()) . '.',
            )
            : $mark;
    }

    /**
     * Every name there is, of marks and signs.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return [...array_column(self::cases(), 'value'), ...array_column(Sign::cases(), 'value')];
    }
}
