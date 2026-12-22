<?php

declare(strict_types=1);

// How long the panel takes, and how much of it is the database: php tools/measure-requests.php
// It asks the demo in this process, so neither a socket nor a browser is in the times. Fill the demo first.

use Crab\Cache\ArrayStore;
use Crab\Contracts\Cache\Store;
use Crab\Contracts\Database\Database as DatabaseContract;
use Crab\Database\Database;
use Crab\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

const TIMES = 300;

final class TimedStatement extends PDOStatement
{
    public static float $spent = 0.0;
    public static int $count = 0;

    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        return self::timed(fn(): bool => parent::execute($params));
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        // SQLite works out the rows as they are fetched.
        return self::timed(fn(): array => parent::fetchAll($mode, ...$args), false);
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
    {
        return self::timed(fn(): mixed => parent::fetch($mode, $orientation, $offset), false);
    }

    private static function timed(Closure $do, bool $counts = true): mixed
    {
        $start = hrtime(true);
        $answer = $do();
        self::$spent += (hrtime(true) - $start) / 1e6;
        self::$count += (int) $counts;
        return $answer;
    }
}

$app = require dirname(__DIR__) . '/demo/app.php';
$app->container->instance(Store::class, new ArrayStore());
$app->container->instance(DatabaseContract::class, new Database(static function (): PDO {
    $pdo = new PDO(getenv('DB_DSN') ?: 'sqlite:' . dirname(__DIR__) . '/demo/storage/demo.sqlite', getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null);
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [TimedStatement::class]);
    return $pdo;
}, max: 1));
$cookie = '';
$ask = static function (string $method, string $path, string $body = '') use ($app, &$cookie): string {
    $answer = $app->handle(new Request(
        $method,
        'http://127.0.0.1' . $path,
        [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Sec-Fetch-Site' => 'same-origin',
            'Cookie' => $cookie,
        ],
        $body,
        serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
    ));
    if ($answer->getStatusCode() >= 400) {
        throw new RuntimeException("{$method} {$path} answered {$answer->getStatusCode()}: {$answer->getBody()}");
    }
    $cookie = explode(';', $answer->getHeaderLine('Set-Cookie') ?: $cookie)[0];
    return (string) $answer->getBody();
};
$ask('POST', '/admin/api/session', '{"name":"admin","password":"password"}');
$next = json_decode($ask('GET', '/admin/api/r/games?sort=title'), true)['next'];
$change = json_encode([
    'resource' => 'news',
    'turn' => 1,
    'values' => [
        'title' => 'Hello, World', 'slug' => '', 'summary' => '', 'kind' => 'event', 'section' => '',
        'is_published' => true, 'published_at' => '2026-12-22T12:00',
    ],
    'changed' => ['title', 'kind'],
    'byHand' => ['title'],
], JSON_THROW_ON_ERROR);
$measured = [
    'A route of the application alone' => ['GET', '/'],
    'The menu' => ['GET', '/admin/api/panel'],
    'A page' => ['GET', '/admin/api/p/welcome'],
    'A form' => ['GET', '/admin/api/r/news/new'],
    'A live change' => ['POST', '/admin/api/live', $change],
    'Players: 2,000, 25 shown, counted' => ['GET', '/admin/api/r/players'],
    '  by storage, which is computed' => ['GET', '/admin/api/r/players?sort=-storage'],
    '  searched' => ['GET', '/admin/api/r/players?q=ada+example'],
    'Games: 10,000' => ['GET', '/admin/api/r/games'],
    '  the second page by title' => ['GET', "/admin/api/r/games?sort=title&after={$next}"],
    '  by their player' => ['GET', '/admin/api/r/games?sort=player.name'],
    '  by a count' => ['GET', '/admin/api/r/games?sort=-saves_count'],
    '  searched, their player too' => ['GET', '/admin/api/r/games?q=silva'],
    'Saves: 5,000, made from the model' => ['GET', '/admin/api/r/saves'],
    'A player' => ['GET', '/admin/api/r/players/1'],
    '  their games' => ['GET', '/admin/api/part?resource=players&key=1&id=3'],
    '  their games by system, from PHP' => ['GET', '/admin/api/part?resource=players&key=1&id=4'],
];
printf("%-38s %8s %10s %10s %10s\n", TIMES . ' times each, median ms', 'queries', 'all', 'database', 'the rest');
foreach ($measured as $what => $asked) {
    // The first few read classes from disk, which a worker does once.
    for ($i = 0; $i < 10; $i++) {
        $ask(...$asked);
    }
    $all = $rest = [];
    for ($i = 0; $i < TIMES; $i++) {
        TimedStatement::$spent = 0.0;
        TimedStatement::$count = 0;
        $start = hrtime(true);
        $ask(...$asked);
        $all[$i] = (hrtime(true) - $start) / 1e6;
        $rest[$i] = $all[$i] - TimedStatement::$spent;
    }
    sort($all);
    sort($rest);
    $middle = intdiv(TIMES, 2);
    printf("%-38s %8d %10.2f %10.2f %10.2f\n", $what, TimedStatement::$count, $all[$middle], $all[$middle] - $rest[$middle], $rest[$middle]);
}
