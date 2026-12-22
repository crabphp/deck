<?php

declare(strict_types=1);

namespace Crab\Deck\Tests\Support;

use Crab\App;
use Crab\Cache\ArrayStore;
use Crab\Contracts\Cache\Store;
use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database as DatabaseContract;
use Crab\Contracts\Database\Migration;
use Crab\Database\Database;
use Crab\Database\Mysql\Connection as MysqlConnection;
use Crab\Database\Schema;
use Crab\Testing\Api;
use Crab\Testing\FrozenClock;
use Demo\Console\Fill;
use PHPUnit\Framework\TestCase;

/**
 * The demo, on a database of its own, SQLite and MySQL alike, which notes every statement it runs.
 */
abstract class DemoTestCase extends TestCase
{
    protected const string NOW = '2026-12-22 12:00:00';

    protected App $app;
    protected Database $db;

    /**
     * @var \ArrayObject<int, string>
     */
    protected \ArrayObject $statements;

    /**
     * MySQL is there when CRAB_TEST_MYSQL_DSN names one that may be emptied, once by PDO and once by Crab's own driver.
     *
     * @return iterable<string, array{string}>
     */
    public static function drivers(): iterable
    {
        yield 'sqlite' => ['sqlite'];
        if (getenv('CRAB_TEST_MYSQL_DSN') !== false) {
            yield 'mysql' => ['mysql'];
            yield 'mysql-async' => ['mysql-async'];
        }
    }

    /**
     * @param int $of One row of the demo's in so many; 0 for none.
     */
    protected function start(string $driver = 'sqlite', int $of = 20): void
    {
        $dsn = $driver === 'sqlite' ? 'sqlite::memory:' : (string) getenv('CRAB_TEST_MYSQL_DSN');
        $this->statements = new \ArrayObject();
        $statements = $this->statements;
        $this->db = new Database(
            static function () use ($dsn, $statements): \PDO {
                $pdo = new \PDO(
                    $dsn,
                    getenv('CRAB_TEST_MYSQL_USER') ?: 'root',
                    getenv('CRAB_TEST_MYSQL_PASSWORD') ?: '',
                );
                $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [NotedStatement::class, [$statements]]);
                return $pdo;
            },
            max: 1,
            factory: $driver === 'mysql-async'
                ? static fn(): MysqlConnection => new MysqlConnection(
                    $dsn,
                    getenv('CRAB_TEST_MYSQL_USER') ?: 'root',
                    getenv('CRAB_TEST_MYSQL_PASSWORD') ?: '',
                )
                : null,
        );
        $app = require dirname(__DIR__, 2) . '/demo/app.php';
        self::assertInstanceOf(App::class, $app);
        $this->app = $app;
        $app->container->instance(Clock::class, new FrozenClock(self::NOW));
        $app->container->instance(Store::class, new ArrayStore());
        $app->container->instance(DatabaseContract::class, $this->db);
        foreach ([
            'entry_tag',
            'tags',
            'releases',
            'catalogue',
            'replies',
            'covers',
            'news',
            'tickets',
            'saves',
            'games',
            'players',
            'deck_sessions',
            'deck_files',
            'deck_runs',
            'deck_run_rows',
            'jobs',
        ] as $table) {
            $this->db->execute("drop table if exists {$table}");
        }
        foreach (glob(dirname(__DIR__, 2) . '/demo/database/migrations/*.php') ?: [] as $file) {
            $migration = require $file;
            self::assertInstanceOf(Migration::class, $migration);
            $migration->up(new Schema($this->db));
        }
        if ($of > 0) {
            $app->container->get(Fill::class)->rows($of);
        }
        $this->statements->exchangeArray([]);
    }

    protected function visitor(): Api
    {
        return new Api($this->app, ['Sec-Fetch-Site' => 'same-origin']);
    }

    /**
     * Someone signed in, with the cookie they were given.
     */
    protected function as(string $name): Api
    {
        $answer = $this
            ->visitor()
            ->post('/admin/api/session', ['name' => $name, 'password' => 'password'])
            ->assertStatus(200);
        $this->statements->exchangeArray([]);
        return $this->visitor()->withHeaders(['Cookie' => explode(';', $answer->header('Set-Cookie'))[0]]);
    }

    /**
     * Every page of a list, one after the other.
     *
     * @return array{list<string>, int} The rows' keys, and how many pages there were.
     */
    protected function all(Api $api, string $address): array
    {
        $keys = [];
        $after = '';
        $pages = 0;
        do {
            $page = $api->get($address . (str_contains($address, '?') ? '&' : '?') . "after={$after}")->assertStatus(
                200,
            );
            $keys = [...$keys, ...array_column($page->json('rows'), 'key')];
            $after = $page->json('next');
            $pages++;
            self::assertLessThan(200, $pages, "{$address} never ends.");
        } while ($after !== null);
        return [$keys, $pages];
    }
}

final class NotedStatement extends \PDOStatement
{
    /**
     * @param \ArrayObject<int, string> $statements
     */
    protected function __construct(
        private readonly \ArrayObject $statements,
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->statements[] = $this->queryString;
        return parent::execute($params);
    }
}
