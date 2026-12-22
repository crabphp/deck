<?php

declare(strict_types=1);

namespace Demo\Models;

enum Plan: string
{
    case Free = 'free';
    case Plus = 'plus';
    case Pro = 'pro';
}
