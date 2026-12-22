<?php

declare(strict_types=1);

namespace Demo\Models;

enum SaveKind: string
{
    case ByHand = 'by_hand';
    case Automatic = 'automatic';
}
