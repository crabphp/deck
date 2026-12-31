<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Console\Console;
use Crab\Contracts\Container\Container;
use Crab\Contracts\Definitions;
use Crab\Contracts\Plugin;
use Crab\Contracts\Routing\Router;
use Crab\Contracts\Schedule\Schedule;
use Crab\Deck\Commands\Check;
use Crab\Deck\Commands\Clean;
use Crab\Deck\Commands\Install;
use Crab\Deck\Http\ChangeForm;
use Crab\Deck\Http\DeleteRow;
use Crab\Deck\Http\DoAct;
use Crab\Deck\Http\ExportRows;
use Crab\Deck\Http\Gate;
use Crab\Deck\Http\NeverKept;
use Crab\Deck\Http\Preview;
use Crab\Deck\Http\SaveNew;
use Crab\Deck\Http\SaveRow;
use Crab\Deck\Http\SaysFields;
use Crab\Deck\Http\SearchAll;
use Crab\Deck\Http\ShowAct;
use Crab\Deck\Http\ShowApp;
use Crab\Deck\Http\ShowAsset;
use Crab\Deck\Http\ShowCounts;
use Crab\Deck\Http\ShowEdit;
use Crab\Deck\Http\ShowFile;
use Crab\Deck\Http\ShowList;
use Crab\Deck\Http\ShowNew;
use Crab\Deck\Http\ShowOptions;
use Crab\Deck\Http\ShowPage;
use Crab\Deck\Http\ShowPanel;
use Crab\Deck\Http\ShowPart;
use Crab\Deck\Http\ShowRow;
use Crab\Deck\Http\ShowRun;
use Crab\Deck\Http\SignIn;
use Crab\Deck\Http\SignOut;
use Crab\Deck\Http\TakeFile;
use Crab\Deck\Session\SignedIn;
use Crab\Deck\Session\Visitor;
use Crab\Deck\Show\Icons;
use Crab\Deck\Show\Markdown;
use Crab\Http\SameOrigin;

/**
 * Adds the panel, with the resources and pages it is given, in the order of
 * its menu. Register it after TidePlugin:
 *
 *     ->withPlugins([TidePlugin::class, new DeckPlugin([Users::class, Games::class, Growth::class])])
 *
 * Its settings:
 *
 *     path     where the panel is; "/admin"
 *     name     what it is called; the application's name when null
 *     session  seconds a session lasts without being used; 12 hours
 *     stays    whether who is signed in stays so when the browser is closed, for as long as the session lasts; false
 *     zone     the time zone dates are shown and written in, "Asia/Ho_Chi_Minh"; the application's, app.timezone, when null
 *     images   the sites that pictures are shown from beside the application's own, such as that of a CDN: ["https://cdn.example.com"].
 *              A browser asks no other, and in Markdown a picture elsewhere is a link to it
 *
 * With SchedulePlugin before it, `deck:clean` runs every hour.
 *
 * Who is signed in is kept in a table, whose migration `deck:install`
 * writes, and how often signing in was tried in the cache.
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
            ['path' => '/admin', 'name' => null, 'session' => 43_200, 'stays' => false, 'zone' => null, 'images' => []],
            [
                'session' => ['type' => 'integer', 'minimum' => 60],
                'stays' => ['type' => 'boolean'],
                'path' => ['type' => 'string', 'pattern' => '^/', 'examples' => ['/admin']],
                'name' => ['type' => ['string', 'null'], 'minLength' => 1],
                'zone' => ['type' => ['string', 'null'], 'format' => 'timezone', 'examples' => ['Europe/Paris']],
                'images' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'pattern' => '^https?://[a-z0-9.:\\[\\]-]+$'],
                    'examples' => [['https://cdn.example.com']],
                ],
            ],
        );
        // The routes below are made of the path, so it is checked before them and not only before serving.
        $config->check('deck');
        $container->singleton(SignedIn::class, Visitor::class);
        $container->singleton(Icons::class);
        $container->singleton(
            Markdown::class,
            static fn(): Markdown => new Markdown(
                rtrim((string) $config->get('deck.path'), '/'),
                array_values((array) $config->get('deck.images')),
            ),
        );
        $container->get(Definitions::class)->add(new PanelDefinition($this->show, $container));

        $router = $container->get(Router::class);
        $path = rtrim((string) $config->get('deck.path'), '/');
        $routes = static function (Router $router): void {
            $router
                ->middleware(NeverKept::class, SameOrigin::class)
                ->prefix('/api')
                ->group(static function (Router $router): void {
                    $router->post('/session', SignIn::class);
                    $router->delete('/session', SignOut::class);
                });
            $router
                ->middleware(NeverKept::class, Gate::class, SameOrigin::class, SaysFields::class)
                ->prefix('/api')
                ->group(static function (Router $router): void {
                    $router->get('/panel', ShowPanel::class);
                    $router->get('/p/{page}', ShowPage::class);
                    $router->get('/part', ShowPart::class);
                    $router->get('/r/{resource}', ShowList::class);
                    $router->get('/counts/{resource}', ShowCounts::class);
                    $router->post('/export/{resource}', ExportRows::class);
                    $router->get('/search', SearchAll::class);
                    $router->get('/r/{resource}/new', ShowNew::class);
                    $router->post('/r/{resource}', SaveNew::class);
                    $router->get('/r/{resource}/{key}', ShowRow::class);
                    $router->patch('/r/{resource}/{key}', SaveRow::class);
                    $router->delete('/r/{resource}/{key}', DeleteRow::class);
                    $router->get('/r/{resource}/{key}/edit', ShowEdit::class);
                    $router->get('/act', ShowAct::class);
                    $router->post('/act', DoAct::class);
                    $router->get('/runs/{run}', ShowRun::class);
                    $router->post('/live', ChangeForm::class);
                    $router->get('/options', ShowOptions::class);
                    $router->post('/files', TakeFile::class);
                    $router->get('/file', ShowFile::class);
                    $router->post('/preview', Preview::class);
                });
            $router->get('/assets/{file}', ShowAsset::class);
            // Every other address is a screen, which the interface draws.
            $router->get('/{screen:(?!api/|assets/).+}', ShowApp::class);
        };
        $router->get($path === '' ? '/' : $path, ShowApp::class);
        if ($path === '') {
            $routes($router);
        } else {
            // People type the slash, and proxies add it.
            $router->get($path . '/', ShowApp::class);
            $router->prefix($path)->group($routes);
        }

        if ($container->has(Console::class)) {
            $container->get(Console::class)->add('deck:check', Check::class);
            $container->get(Console::class)->add('deck:install', Install::class);
            $container->get(Console::class)->add('deck:clean', Clean::class);
            if ($container->has(Schedule::class)) {
                $container->get(Schedule::class)->command('deck:clean')->hourly();
            }
        }
    }
}
