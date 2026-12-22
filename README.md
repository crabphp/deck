# Deck

An admin panel for the [Crab framework](https://github.com/crabphp/framework): resources, actions, forms and reports, written in PHP alone. The interface is a React application that ships built, so whoever installs Deck needs no Node.

Being built: lists, pages, actions and forms are there, reports are not. How it feels to write is in [docs/design.md](docs/design.md), and how it is built in [docs/plan.md](docs/plan.md).

## Try the demo

With this repository beside `framework` and `tide`, and after `composer install`:

```sh
php demo/cua demo:fill    # makes the tables and fills them
php demo/cua start        # http://127.0.0.1:8099/admin
```

Sign in as `admin`, who may do everything, or as `support`, who sees players and tickets and replies to these, both with the password `password`. `DEMO_DELAY=100` adds 100 ms to each answer. For a second demo beside the first, give each command `DEMO_PORT=8101 DEMO_STORAGE=/tmp/deck`: the port, and a folder for its database and files.

## In an application

```php
->withPlugins([TidePlugin::class, new DeckPlugin([Players::class, Games::class])])
```

1. Bind a class of yours to `Crab\Deck\Access`: who may sign in, and what each may see. Without it Deck starts only with `app.debug` on, and answers only the machine it runs on.
2. `php cua deck:install`, then `php cua migrate`, for Deck's tables: who is signed in, files that wait to be saved, and actions that go on in the queue. Do both again after an update.
3. Behind a proxy, set `app.url` to the public address. When it is `https://...`, the cookie is sent over HTTPS alone.

4. For uploads larger than about 900 KB, raise `server.max_body`. A field that takes more than the server does is told when it starts.
5. For actions that are `queued()`, add `QueuePlugin`, and run `php cua queue:install`.

A resource needs nothing but `public string $model`. The demo has one of that kind, `Saves`, and others that say more.

### Actions and forms

`public array $can = ['create', 'edit', 'delete'];` gives a resource its form and the buttons for it. Without a `form()` one is made from the model. Everything else that can be done is an action:

```php
$table
    ->actions(self::ban(), EditAction::make()->quiet())
    ->bulkActions(Action::make('find-boxart')->queued()->run(FindBoxart::class), DeleteAction::make());

public static function ban(): Action
{
    return Action::make('ban')
        ->danger()
        ->confirm('Ban this player?', 'They are signed out everywhere.')
        ->schema(TextInput::make('reason')->max(255))
        ->visible(fn (Player $player): bool => $player->banned_at === null)
        ->run(BanPlayer::class)
        ->done('Player banned');
}
```

- `run()` takes a closure, or a class with `handle()`, and gives it the row, the form's values as `Data`, the `Person` and any service, by type. For several rows it is called for each, or once when it takes `array $rows`.
- What cannot be done throws `new Failed('Why')`, or `Failed::under('reason', 'Why')` for a field.
- `Access::may()` is asked for each action by its name: first without a row, for whether it is there at all, then with each row.
- What nobody fills in is added by the resource's `saving(array $values, State $state, Person $person): array`. `$form->saveWith(SaveGame::class)` saves in a way of your own.
- A link to a row is `Players::to($id)`, in `link()`, `rowLink()`, `url()` and `Done::to()` alike.
- `Upload` keeps a file on a disk and its path in the property, or hands it to a class of yours with `store()`. There, `File::keep()` copies it, and takes the copy away again when the rest cannot be saved.
- Each change dispatches a `Crab\Deck\Changed`: who, what, which row, and what was filled in. Listen for it to keep a log.

## Working on it

`composer format:check`, `composer lint`, `composer protocol:check` and `composer test`; in `ui/`, `npm ci`, `npm run check` and `npm run build`. The build in `resources/dist` is committed. `composer protocol` writes the interface's types from the PHP.

The tests of lists also run on MySQL when `CRAB_TEST_MYSQL_DSN` names a database that may be emptied, such as `mysql:host=127.0.0.1;port=3399;dbname=crab_test`, as `CRAB_TEST_MYSQL_USER` (`root`) and `CRAB_TEST_MYSQL_PASSWORD` (none). `php tools/measure-requests.php` says how long each answer takes, and how much of it is the database.
