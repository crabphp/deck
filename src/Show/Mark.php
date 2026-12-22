<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * The marks an icon can be, in a row and in the menu. The interface draws
 * each itself and knows them all by name.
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
    case Edit = 'edit';
    case Eye = 'eye';
    case Plus = 'plus';
    case Download = 'download';
    case Upload = 'upload';
    case Search = 'search';
    case Refresh = 'refresh';
    case Link = 'link';
    case Reply = 'reply';
    case Play = 'play';
    case Ban = 'ban';
    case Lock = 'lock';
    case Unlock = 'unlock';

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
