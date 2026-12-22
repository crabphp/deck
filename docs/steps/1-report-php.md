# Step 1: report of the PHP

2026-12-22. All eight points of deck-php's part are built, tested, and were used through the interface.

```sh
php demo/cua demo:fill && php demo/cua start     # http://127.0.0.1:8099/admin
```

`admin` sees everything, `support` players and tickets, both with `password`. Player 1 has the longest page; players 2 to 11 have odd names.

## What is there

- **Tables** as in the design, with search, sorts, filters, computed values and pages by cursor.
- **Related lists**, and tables whose rows PHP makes, each asked for by its place on the page.
- **What is left out is made from the model.** `Saves` in the demo is one line: columns, filters, search, a page, and links to what a save belongs to.
- **Signing in**, `deck_sessions`, `deck:install`, limits on tries, and the proxy headers from your review.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| Queries of a demo list, beside the one for the session | 1 to 4 | 5 |
| What Deck adds to a request, median | at most 1.8 ms | 5 ms |
| Players, 2,000 rows, whole request | 2.2 ms SQLite, 5.1 ms MySQL | |
| Slowest list tried: 10,000 games searched, their players too | 6.3 ms SQLite, 25 ms MySQL | |
| Last key to slug, with 0, 100 and 300 ms added | 273, 374, 575 ms | |

In one process on this machine, without a socket: `tools/measure-requests.php`, 300 times each. Tables far larger than the demo's were not measured.

## What was shown

209 PHP tests. Those of lists run on SQLite, MySQL by PDO, and MySQL by Crab's own driver, and CI now has a MySQL.

- Every sortable column of the five lists, both ways, page by page: each row once, in the database's own order.
- Unknown sorts, filters, options, cursors and parts are refused, and none reaches SQL.
- An "or" in one condition lets no other be passed by: not a filter, not a relation, not a key in the address.
- `support` gets nothing of games: menu, addresses, parts, sorts, filters, or a word on a player's page.
- A wrong password and an unknown name get the same words after the same 0.6 seconds.
- Two people at once in one worker, each waiting inside the other's list, get their own.

Found by using it, and mended: `/admin/` was not found; sorting by a long text made an address too long to send; `Saves` could not be searched.

## Where I left the step or the design

1. **No `select()`: rows are read whole.** `Access::may()` is given each row, and so are closures. With columns left out, `may()` would fail in some lists and not in others. A table with very large columns pays for it.
2. **A row that `may()` refuses is left out of the list**, so a page can be shorter and `counted()` a little high. For many such rows, `query()` is the place.
3. **`query()`, `title()` and `badge()` are not declared in `Resource`**, since each takes its own model's class, which PHP would refuse in a child. A misspelt one is therefore not noticed.
4. `query()` may not order or limit; it is refused when the list is asked for, not at the start.
5. **`Computed` is given `$rows`**, and gives values by key or in order. The design says so now, and its `Access` is the one that was built.
6. A path in a filter, `SelectFilter::make('category.name')`, offers what the rows belong to: at most 500.
7. `searchable`, `sortable` and filters are refused where PHP makes the rows.
8. A `Page` has `$label`, `$group` and `$mark` too. A table on a page waits for step 4.
9. A layout with nothing in it for this person or row is not sent.
10. A session lasts 12 hours without use (`deck.session`), and its cookie ends with the browser.
11. Tries: 10 for a name in 10 minutes, 30 for an address in 5. **Someone can keep a name out for as long as they go on trying it.** That is the price of a limit by name.
12. The protocol's changes are in `1-looking.md`.

## For you to decide

1. **Tide.** Sorting and searching by a relation needs its keys, which `Description` does not tell. `Table/Path.php` reads Tide's internal map, and `Reader.php` its internal builder. Both should be made public in Tide.
2. **Links to other rows** have `/admin` written in them: `link('/admin/r/players/7')`, while `rowLink()` takes `/r/players/7`. One way for both would be better.
3. Should a related list leave out the column of the row it stands on by itself? The demo does it by hand.

## Not checked

- A real HTTPS address and a real proxy; both are tested with made requests only.
- MariaDB, and MySQL older than 8.4.
- SQLite ignores case only for plain letters: "Đ" does not find "đ".
