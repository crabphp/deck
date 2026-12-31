<?php

declare(strict_types=1);

use Crab\App;
use Crab\Deck\DeckPlugin;
use Crab\Queue\QueuePlugin;
use Crab\Tide\TidePlugin;
use Demo\Admin\Catalogue;
use Demo\Admin\Games;
use Demo\Admin\Growth;
use Demo\Admin\News;
use Demo\Admin\Overview;
use Demo\Admin\Players;
use Demo\Admin\Saves;
use Demo\Admin\Tickets;
use Demo\Admin\Welcome;
use Demo\Delay;
use Demo\Setup;

// A small library of games with its players, for trying Deck out: sign in as admin or support, with "password".
return App::configure(__DIR__)
    // A second one beside the first needs a folder of its own: DEMO_STORAGE=/tmp/deck DEMO_PORT=8101 php demo/cua start.
    ->withStorage(getenv('DEMO_STORAGE') ?: __DIR__ . '/storage')
    ->withPlugins([
        QueuePlugin::class,
        TidePlugin::class,
        new DeckPlugin([
            Overview::class,
            Players::class,
            Tickets::class,
            Games::class,
            Catalogue::class,
            News::class,
            Saves::class,
            Growth::class,
            Welcome::class,
        ]),
    ])
    ->withMiddleware(Delay::class)
    ->withRouting(routes: 'routes/web.php', commands: 'routes/console.php')
    ->withSetup(Setup::class)
    ->create();
