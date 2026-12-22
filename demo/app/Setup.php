<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Container\Container;
use Crab\Contracts\Plugin;
use Crab\Deck\Access;

final class Setup implements Plugin
{
    public function register(Container $container): void
    {
        $container->singleton(Access::class, Staff::class);
    }
}
