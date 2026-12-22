<?php

declare(strict_types=1);

use Crab\App;
use Crab\Deck\DeckPlugin;
use Crab\Tide\TidePlugin;
use Demo\Admin\Games;
use Demo\Admin\News;
use Demo\Admin\Players;
use Demo\Admin\Saves;
use Demo\Admin\Tickets;
use Demo\Admin\Welcome;
use Demo\Delay;
use Demo\Setup;

// A small library of games with its players, for trying Deck out: sign in as admin or support, with "password".
return App::configure(__DIR__)
    ->withPlugins([
        TidePlugin::class,
        new DeckPlugin([Welcome::class, Players::class, Tickets::class, Games::class, Saves::class, News::class]),
    ])
    ->withMiddleware(Delay::class)
    ->withRouting(routes: 'routes/web.php', commands: 'routes/console.php')
    ->withSetup(Setup::class)
    ->create();
