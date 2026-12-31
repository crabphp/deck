# Deck

An admin panel for the [Crab framework](https://github.com/crabphp/framework): resources, actions, forms and reports, written in PHP alone. The interface is a React application that ships built, so whoever installs Deck needs no Node.

Before 1.0 a minor version may change what an application writes; [CHANGELOG.md](CHANGELOG.md) says what, and how to [update from 0.1](CHANGELOG.md#updating-from-01). How it feels to write is in [docs/design.md](docs/design.md), and how it is built in [docs/plan.md](docs/plan.md). Whoever comes from Filament finds what is written how in [docs/from-filament.md](docs/from-filament.md).

## Try the demo

With this repository beside `framework` and `tide`, and after `composer install`:

```sh
php demo/cua demo:fill    # makes the tables and fills them
php demo/cua start        # http://127.0.0.1:8099/admin
```

Sign in as `admin`, who may do everything, or as `support`, who sees players and tickets and replies to these, both with the password `password`. `DEMO_DELAY=100` adds 100 ms to each answer. Its players, tickets, games and numbers are made up, and none of them is in the package. For a second demo beside the first, give each command `DEMO_PORT=8101 DEMO_STORAGE=/tmp/deck`: the port, and a folder for its database and files.

## In an application

```php
->withPlugins([TidePlugin::class, new DeckPlugin([Players::class, Games::class])])
```

1. Bind a class of yours to `Crab\Deck\Access`: who may sign in, what each may do, and with `rows()` which rows of a resource each sees at all. Without it Deck starts only with `app.debug` on, and answers only the machine it runs on. Give a `Person` a `stamp`, such as the hash of their password, and a change of it signs them out everywhere.
2. `php cua deck:install`, then `php cua migrate`, for Deck's tables: who is signed in, files that wait to be saved, and actions that go on in the queue. Do both again after an update.
3. Behind a proxy, set `app.url` to the public address. When it is `https://...`, the cookie is sent over HTTPS alone.

4. For uploads larger than about 900 KB, raise `server.max_body`. A field that takes more than the server does is told when it starts.
5. For actions that are `queued()`, add `QueuePlugin`, and run `php cua queue:install`.

6. With `SchedulePlugin` before `DeckPlugin`, `deck:clean` runs every hour: it clears away files that were sent and never saved, and sessions and actions that are over. Without it, run it by your own clock.
7. `'zone' => 'Asia/Ho_Chi_Minh'` in `config/deck.php` is the zone dates are shown and written in. They are kept in the application's own.
8. `'images' => ['https://cdn.example.com']` there names the sites pictures are shown from beside the application's own. The page's policy lets a browser ask no other.
9. Where each release has a folder of its own, let the releases share the cache, in the database or in a folder outside of them: what was done by a press of a button is remembered there, so that it is not done twice.

A resource needs nothing but `public string $model`. The demo has one of that kind, `Saves`, and others that say more.

### Lists

```php
return $table
    ->columns(
        // A picture, the name, and a smaller line under it, in one cell. The search looks in both.
        Text::make('name')->searchable()->sortable()->under(Text::make('email')->searchable())->picture('avatar'),
        Text::make('plan')->icon(['pro' => 'cards-02'])->iconColor(['pro' => 'amber'])->sortable(),
        Text::make('seen_at')->label('Last seen')->since(short: true)->sortable(),
    )
    ->filters(SelectFilter::make('plan')->multiple())
    ->views(
        View::make('All players'),
        View::make('Paying')->filter('plan', ['plus', 'pro'])->sort('seen_at', 'desc'),
    )
    ->counted()
    ->summary(fn (PlayerQuery $players): array => ['banned' => $players->whereNotNull('banned_at')->count()])
    ->exportable();
```

- A row opens beside its list, with all that its page has. `opensPage()` has it open the page at once, and `rowLink()` leads anywhere else.
- `counted()` says how many rows there are, in each view and for each choice of a filter too. Each is a question to the database, so leave it out where a table is large.
- `views()` are for everyone. Those someone makes themselves, how high their rows are and which columns they see are kept in their browser, and are not the application's to read.
- `exportable()` offers the rows as a file of comma-separated values: those that are chosen, or all there are for what is asked, with the columns that are seen. `Access::may()` is asked for `export`. Numbers and dates are written whole, dates with their zone. A text that begins like a formula has a `'` before it.
- `SelectFilter::multiple()` gives the closure of its `query()` a list.
- The search over everything, Ctrl K, asks each resource in the menu that this person may see, in what its table says is `searchable()`. `public bool $inSearch = false;` leaves one out.

### A row's page

```php
return $infolist
    ->picture('avatar')
    ->under(Text::make('email')->copyable())
    ->marks(PlanBadge::make(), Text::make('status')->badge(['banned' => 'red']))
    ->schema(
        Section::make()->facts()->schema(Text::make('seen_at')->since(), Text::make('games_count'), Text::make('created_at')),
        Talk::make('Conversation', fn (Ticket $ticket): array => [
            Message::make($ticket->player->name, $ticket->body, $ticket->created_at),
            ...array_map(fn (Reply $reply) => Message::make($reply->staff, $reply->body, $reply->created_at)->ours(), $ticket->replies),
        ]),
        Related::make('games', Games::class)->table(fn (Table $table) => $table->perPage(5)->cards()),
    )
    ->actions(self::reply()->open(), EditAction::make());
```

`open()` keeps an action's form open at the foot of the page, for what one mostly comes for.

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
- `queued(tries: 3)` tries a row again when it failed for a reason that may pass, or its worker died. Say it only of what does no harm when it is done twice. Otherwise such a row is left for a person to look at. The queue gives a job to another worker after `queue.retry_after` seconds without a sign of the first, so keep that longer than the work may block.
- When two people change the same field of a row, the second is told what the first wrote, and decides. Fields that only one of them changed are saved. A row is locked while it is saved, and read again before.
- One closure answers everyone, for as long as the worker lives. A `static` in it, or something it takes by reference, would keep what is one person's for the next, so the server does not start with one. The same goes for the properties of a class with `handle()`, which nothing can check for you.
- What nobody fills in is added by the resource's `saving(array $values, State $state, Person $person): array`. `$form->saveWith(SaveGame::class)` saves in a way of your own.
- A link to a row is `Players::to($id)`, in `link()`, `rowLink()`, `url()` and `Done::to()` alike.
- `Upload` keeps a file on a disk and its path in the property. One with a row of its own is kept by you, in two steps, so that no file is left that no row names, not even by a server that is killed in between:

  ```php
  Upload::make('cover')
      ->images()
      // Before the transaction of the form: where it is to be. Deck notes the place and copies the file there.
      ->place(function (File $file): string {
          $path = 'covers/' . bin2hex(random_bytes(16)) . '.' . $file->extension();
          $file->place($path, 'cloud');
          return $path;
      })
      // In it: makes the row, with what place() gave as $placed, and says $file->keep().
      ->store(StoreCover::class)
      ->current(fn (News $news): ?string => $news->coverUrl())
  ```

  `run()` of an action does the same itself: `$file->place(...)`, and then `$file->keep()` in the transaction that makes the row. A copy that is not kept is taken away.
- Each change dispatches a `Crab\Deck\Changed`: who, what, which row, and what was filled in. Listen for it to keep a log.

### Pages and reports

```php
final class Growth extends Page
{
    public string $mark = 'chart-line-data-01';

    public function filters(): array
    {
        return [SelectFilter::make('window')->options(['7' => '7 days', '30' => '30 days'])->default('30')];
    }

    public function content(): array
    {
        return [
            Stats::make('Money', fn (Data $filters, GrowthReport $growth): array => [
                Stat::make('New', $growth->new($filters->window))->against($growth->before($filters->window), 'the days before'),
                Stat::make('Earned a month', $growth->monthly())->unit('USD'),
            ])->anchor('money')->wide(),
            Chart::line('Earned', fn (Data $filters, GrowthReport $growth): array => $growth->byDay($filters->window))->unit('USD'),
            Table::make('Top games')->rows(fn (GrowthReport $growth): array => $growth->games())->columns(Text::make('title')),
            Related::make('newest', Players::class)->label('Newest players')->every(60),
        ];
    }
}
```

- The first class given to `DeckPlugin` is where people arrive.
- `Stat::make('Joined', 360)->chart(['labels' => $weeks, 'series' => ['Now' => $now, 'Before' => $before]], lines: ['Before'])` draws its chart under the numbers when it is chosen.
- `Chart::rank()` compares, and `link()` leads on from each bar; `share()` is the parts of a whole; `heat()` is boxes, such as the hours of a week.
- `span(5)` and `span(7)` stand in one line of twelve, and `more('/r/players')` leads to the rest.
- Numbers, charts and tables are each asked for on their own, when they come near being seen. A slow or broken one holds up no other. A value with `state()` and a `Note` are written with the page, so they should be quick.
- `every(60)` asks again while someone looks, `anchor('money')` is what `#money` leads to, and `visible()` leaves a part out.
- Keep a costly report in the cache, as [demo/app/GrowthReport.php](demo/app/GrowthReport.php) does: several parts ask for it at the same moment.
- `Stats` and `Chart` stand in an infolist too, where their closures are given the row.

### Icons

Any icon of Hugeicons' free set, by its name at [hugeicons.com/icons](https://hugeicons.com/icons): `mark('user-group')`, `icon(['pro' => 'star'])`. A name that is none stops the server from starting and offers the closest. They are in `resources/icons`, written once from the package `@hugeicons/core-free-icons` 4.5.1 by `tools/write-icons.mjs`, under the MIT licence, © 2025 Hugeicons ([resources/icons/LICENSE.md](resources/icons/LICENSE.md)).

### Letters

The interface is written in Inter, which it sends itself, for Latin letters and Vietnamese; others are the system's. Inter is © 2016 The Inter Project Authors, under the SIL Open Font License 1.1 ([resources/fonts/LICENSE.txt](resources/fonts/LICENSE.txt)). Deck itself is under the MIT licence.

### Markdown

`Text::make('body')->markdown()` and the look of a `MarkdownEditor` are written by one writer. With `league/commonmark` in the application it is that, with GitHub's additions. Tags in the text stay text, and links lead only to the web, to a mail or to a screen of the panel. A picture is shown when it is on a site that `deck.images` names, and is a link to it otherwise, as its site would else be told who reads the text.

## Working on it

`composer format:check`, `composer lint`, `composer protocol:check` and `composer test`; in `ui/`, `npm ci`, `npm run check` and `npm run build`. The build in `resources/dist` is committed. `composer protocol` writes the interface's types from the PHP.

The tests of lists also run on MySQL when `CRAB_TEST_MYSQL_DSN` names a database that may be emptied, such as `mysql:host=127.0.0.1;port=3399;dbname=crab_test`, as `CRAB_TEST_MYSQL_USER` (`root`) and `CRAB_TEST_MYSQL_PASSWORD` (none). `php tools/measure-requests.php` says how long each answer takes, and how much of it is the database; `tools/measure-large.php` which queries are slow on large tables, and why.
