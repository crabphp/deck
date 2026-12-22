<?php

declare(strict_types=1);

// What Deck adds to a request, without the database: php tools/measure-requests.php
// It asks the demo in this process, so neither a socket nor a browser is in the times.

use Crab\Contracts\Database\Database;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Http\Request;
use Demo\Models\Player;

require dirname(__DIR__) . '/vendor/autoload.php';

const TIMES = 1_000;

$app = require dirname(__DIR__) . '/demo/app.php';
$ask = static function (string $method, string $path, string $body = '') use ($app): void {
    $status = $app->handle(new Request(
        $method,
        'http://127.0.0.1' . $path,
        ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Sec-Fetch-Site' => 'same-origin'],
        $body,
        serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
    ))->getStatusCode();
    if ($status >= 400) {
        throw new RuntimeException("{$method} {$path} answered {$status}; run php demo/cua demo:fill first.");
    }
};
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
$players = $app->container->get(Panel::class)->resource('players') ?? throw new LogicException('The demo has players.');
$app->container->get(Database::class);
$row = $players->infolist->read(Player::class, 1) ?? throw new RuntimeException('Run php demo/cua demo:fill first.');
$person = new Person('1', 'Ada');

$measured = [
    'A route of the application alone' => static fn() => $ask('GET', '/'),
    'GET  /api/panel' => static fn() => $ask('GET', '/admin/api/panel'),
    'GET  /api/p/welcome' => static fn() => $ask('GET', '/admin/api/p/welcome'),
    'GET  /api/r/news/new' => static fn() => $ask('GET', '/admin/api/r/news/new'),
    'POST /api/live' => static fn() => $ask('POST', '/admin/api/live', $change),
    'Drawing a player already read, as JSON' => static fn() => json_encode($players->infolist->draw($row, $person), JSON_THROW_ON_ERROR),
    'GET  /api/r/players/1, database included' => static fn() => $ask('GET', '/admin/api/r/players/1'),
];
printf("%-42s %10s %10s\n", TIMES . ' times each, in ms', 'median', 'slowest');
foreach ($measured as $what => $do) {
    // The first few read classes from disk, which a worker does once.
    for ($i = 0; $i < 20; $i++) {
        $do();
    }
    $times = [];
    for ($i = 0; $i < TIMES; $i++) {
        $start = hrtime(true);
        $do();
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    sort($times);
    printf("%-42s %10.3f %10.3f\n", $what, $times[intdiv(TIMES, 2)], $times[TIMES - 1]);
}
