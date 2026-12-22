<?php

declare(strict_types=1);

namespace Demo\Models;

enum Priority: int
{
    case Low = 0;
    case Normal = 1;
    case High = 2;
}
