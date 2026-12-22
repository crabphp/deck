# Deck

An admin panel for the [Crab framework](https://github.com/crabphp/framework): resources, actions, forms and reports, written in PHP alone. The interface is a React application that ships built, so whoever installs Deck needs no Node.

Being built. How it feels to write is in [docs/design.md](docs/design.md), and how it is built in [docs/plan.md](docs/plan.md).

## Try the demo

With this repository beside `framework` and `tide`, and after `composer install`:

```sh
php demo/cua demo:fill    # makes the tables and fills them
php demo/cua start        # http://127.0.0.1:8099/admin
```

Sign in as `admin`, who sees everything, or as `support`, who sees players and tickets, both with the password `password`. `DEMO_PORT=8101` serves it on another port, and `DEMO_DELAY=100` adds 100 ms to each answer.

## In an application

```php
->withPlugins([TidePlugin::class, new DeckPlugin([Players::class, Games::class])])
```

1. Bind a class of yours to `Crab\Deck\Access`: who may sign in, and what each may see. Without it Deck starts only with `app.debug` on, and answers only the machine it runs on.
2. `php cua deck:install`, then `php cua migrate`, for the table of who is signed in.
3. Behind a proxy, set `app.url` to the public address. When it is `https://...`, the cookie is sent over HTTPS alone.

A resource needs nothing but `public string $model`. The demo has one of that kind, `Saves`, and others that say more.

## Working on it

`composer format:check`, `composer lint`, `composer protocol:check` and `composer test`; in `ui/`, `npm ci`, `npm run check` and `npm run build`. The build in `resources/dist` is committed. `composer protocol` writes the interface's types from the PHP.

The tests of lists also run on MySQL when `CRAB_TEST_MYSQL_DSN` names a database that may be emptied, such as `mysql:host=127.0.0.1;port=3399;dbname=crab_test`, as `CRAB_TEST_MYSQL_USER` (`root`) and `CRAB_TEST_MYSQL_PASSWORD` (none). `php tools/measure-requests.php` says how long each answer takes, and how much of it is the database.
