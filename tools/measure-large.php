<?php

declare(strict_types=1);

// How the lists do on large tables: which of their queries are slow, and why.
//     DB_DSN='mysql:host=127.0.0.1;port=3401;dbname=big' DB_USER=root php tools/measure-large.php
// It asks the demo in this process, each address three times, and tells the fastest, with the plan of each query that
// took longer than 50 ms. A query is given up after 3 seconds.

use Crab\Cache\ArrayStore;
use Crab\Contracts\Cache\Store;
use Crab\Contracts\Database\Database as DatabaseContract;
use Crab\Database\Database;
use Crab\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

const SLOW = 50.0;

final class NotedQuery extends PDOStatement
{
    /**
     * @var list<array{string, list<mixed>, float}>
     */
    public static array $asked = [];

    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        $start = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            self::$asked[] = [$this->queryString, $this->given ?? [], (hrtime(true) - $start) / 1e6];
        }
    }

    public function bindValue(int|string $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->given[$param] = $value;
        return parent::bindValue($param, $value, $type);
    }

    private ?array $given = null;
}

$open = static function (): PDO {
    $pdo = new PDO((string) getenv('DB_DSN'), getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null);
    $pdo->exec('set session max_execution_time = 3000');
    return $pdo;
};
$app = require dirname(__DIR__) . '/demo/app.php';
$app->container->instance(Store::class, new ArrayStore());
$app->container->instance(DatabaseContract::class, new Database(static function () use ($open): PDO {
    $pdo = $open();
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [NotedQuery::class]);
    return $pdo;
}, max: 1));
$plain = $open();
$cookie = '';
$ask = static function (string $method, string $path, string $body = '') use ($app, &$cookie): array {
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
    $cookie = explode(';', $answer->getHeaderLine('Set-Cookie') ?: $cookie)[0];
    return ['status' => $answer->getStatusCode()] + (json_decode((string) $answer->getBody(), true) ?? []);
};
$ask('POST', '/admin/api/session', '{"name":"admin","password":"password"}');

$only = $argv[1] ?? '';
$measured = [];
foreach (['players', 'games', 'saves'] as $resource) {
    $list = "/admin/api/r/{$resource}";
    $measured[] = $list;
    foreach ($ask('GET', $list)['columns'] ?? [] as $column) {
        if ($column['sortable'] ?? false) {
            $measured[] = "{$list}?sort={$column['name']}";
            $measured[] = "{$list}?sort=-{$column['name']}";
        }
    }
}
$measured = [
    ...$measured,
    '/admin/api/r/players?q=ada',
    '/admin/api/r/players?filter[banned_at]=yes',
    '/admin/api/r/players?filter[no_games]=1',
    '/admin/api/r/games?q=silver',
    '/admin/api/r/games?q=lunar+harbor',
    '/admin/api/r/games?filter[system]=gba',
    '/admin/api/r/players/1',
    '/admin/api/part?resource=players&key=1&id=3',
    '/admin/api/part?resource=players&key=1&id=4',
    '/admin/api/part?resource=games&key=7&id=2',
    '/admin/api/r/games/new',
    '/admin/api/options?resource=games&field=player_id&q=p777',
    '/admin/api/panel',
];
printf("%-58s %7s %9s\n", 'fastest of three, ms', 'queries', 'all');
foreach (array_filter($measured, static fn(string $path): bool => str_contains($path, $only)) as $path) {
    $best = INF;
    $asked = [];
    $next = null;
    for ($i = 0; $i < 3; $i++) {
        NotedQuery::$asked = [];
        $start = hrtime(true);
        $answer = $ask('GET', $path);
        $time = (hrtime(true) - $start) / 1e6;
        if ($time < $best) {
            [$best, $asked, $next] = [$time, NotedQuery::$asked, $answer['next'] ?? null];
        }
        if ($time > 1_000) {
            break;
        }
    }
    printf("%-58s %7d %9.1f%s\n", substr($path, 11), count($asked), $best, $answer['status'] === 200 ? '' : '  given up');
    foreach ($asked as [$sql, $given, $time]) {
        if ($time < SLOW) {
            continue;
        }
        printf("    %.0f ms: %s\n", $time, preg_replace('/\s+/', ' ', strlen($sql) > 400 ? substr($sql, 0, 400) . '...' : $sql));
        $plan = $plain->prepare('explain ' . $sql);
        $plan->execute(array_values($given));
        foreach ($plan->fetchAll(PDO::FETCH_ASSOC) as $row) {
            echo "        {$row['table']}: {$row['type']}, key ", $row['key'] ?? 'none', ", {$row['rows']} rows, {$row['Extra']}\n";
        }
    }
    if (is_string($next) && str_contains($path, 'sort')) {
        $start = hrtime(true);
        $ask('GET', "{$path}&after={$next}");
        printf("    the page after it: %.1f\n", (hrtime(true) - $start) / 1e6);
    }
}
