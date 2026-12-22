<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Console\Console;
use Crab\Contracts\Container\Container;
use Crab\Contracts\Definitions;
use Crab\Contracts\Plugin;
use Crab\Contracts\Routing\Router;
use Crab\Deck\Commands\Check;
use Crab\Deck\Http\ChangeForm;
use Crab\Deck\Http\Gate;
use Crab\Deck\Http\ShowApp;
use Crab\Deck\Http\ShowAsset;
use Crab\Deck\Http\ShowNew;
use Crab\Deck\Http\ShowPage;
use Crab\Deck\Http\ShowPanel;
use Crab\Deck\Http\ShowRow;
use Crab\Deck\Session\BeforeSignIn;
use Crab\Deck\Session\SignedIn;
use Crab\Http\SameOrigin;

/**
 * Adds the panel, with the resources and pages it is given, in the order of
 * its menu. Register it after TidePlugin:
 *
 *     ->withPlugins([TidePlugin::class, new DeckPlugin([Users::class, Games::class, Growth::class])])
 *
 * Its settings:
 *
 *     path    where the panel is; "/admin"
 *     name    what it is called; the application's name when null
 *
 * The application binds an Access, which says who may use it. Without one
 * the server does not start, unless app.debug is on.
 */
final readonly class DeckPlugin implements Plugin
{
    /**
     * @param list<class-string<Resource|Page>> $show
     */
    public function __construct(
        private array $show = [],
    ) {}

    public function register(Container $container): void
    {
        $config = $container->get(Config::class);
        $config->defaults(
            'deck',
            ['path' => '/admin', 'name' => null],
            [
                'path' => ['type' => 'string', 'pattern' => '^/', 'examples' => ['/admin']],
                'name' => ['type' => ['string', 'null'], 'minLength' => 1],
            ],
        );
        // The routes below are made of the path, so it is checked before them and not only before serving.
        $config->check('deck');
        $container->singleton(SignedIn::class, BeforeSignIn::class);
        $container->get(Definitions::class)->add(new PanelDefinition($this->show, $container));

        $router = $container->get(Router::class);
        $path = rtrim((string) $config->get('deck.path'), '/');
        $routes = static function (Router $router): void {
            $router
                ->middleware(Gate::class, SameOrigin::class)
                ->prefix('/api')
                ->group(static function (Router $router): void {
                    $router->get('/panel', ShowPanel::class);
                    $router->get('/p/{page}', ShowPage::class);
                    $router->get('/r/{resource}/new', ShowNew::class);
                    $router->get('/r/{resource}/{key}', ShowRow::class);
                    $router->post('/live', ChangeForm::class);
                });
            $router->get('/assets/{file}', ShowAsset::class);
            // Every other address is a screen, which the interface draws.
            $router->get('/{screen:(?!api/|assets/).+}', ShowApp::class);
        };
        $router->get($path === '' ? '/' : $path, ShowApp::class);
        if ($path === '') {
            $routes($router);
        } else {
            $router->prefix($path)->group($routes);
        }

        if ($container->has(Console::class)) {
            $container->get(Console::class)->add('deck:check', Check::class);
        }
    }
}
