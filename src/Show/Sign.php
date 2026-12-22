<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * The marks of what can be done, for actions: Action::make('ban')->mark('ban').
 * One of Mark's serves an action as well.
 */
enum Sign: string
{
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
}
