<?php

declare(strict_types=1);

use Crab\Command;
use Demo\Console\Fill;

Command::add('demo:fill', Fill::class);
