# Step 0: report

2026-12-22. Everything in the step is built. **CI is red until Tide's branch `describe` is on GitHub** (see "Not finished").

## What is there

- **Tide**, branch `describe`, one local commit, not pushed: `Description::of(Book::class)` gives columns, key, relations and counts. `../tide` is left on that branch, because Deck needs it.
- **Deck's PHP**: `Call`; the blocks and values; forms with live fields; the panel, described and checked before anything serves; its addresses; `deck:check`.
- **The interface**: React 19 and nothing else at run time, built into `resources/dist`. It draws every block, light and dark, at 390 px without scrolling sideways.
- **The demo**: 2,000 players, 10,000 games, 600 tickets, 40 posts.

```sh
php demo/cua demo:fill
php demo/cua start        # http://127.0.0.1:8099/admin
```

Players, then key 1 (3 is a banned one), shows each layout and value block. News is the trial form.

## Measurements

On this machine, PHP 8.4, headless Chromium.

**Live fields**, last key to the slug on the screen, 30 runs each (`tools/measure-live.mjs`):

| Added to each answer | Median | Slowest |
| --- | --- | --- |
| 0 ms | 272 ms | 301 ms |
| 100 ms | 373 ms | 391 ms |
| 300 ms | 574 ms | 593 ms |

- 250 ms of each is the plan's pause after typing. The rest is the added delay and about 23 ms.
- No letter was lost or moved, also with answers arriving between letters and letters typed in the middle.
- With answers late, out of order and failing, the form was right in the end. When nothing answers it says so, keeps the text and offers "Try again".
- The switch showed its date field in 19 ms, before any answer.
- The three delays were measured side by side in one browser. I did not compare with Filament; whether it *feels* as quick is yours to judge.

**What Deck adds to a request**, 1,000 times each, in one process without a socket (`tools/measure-requests.php`):

| | Median | Slowest |
| --- | --- | --- |
| A route without Deck | 0.004 ms | 1.0 ms |
| Menu | 0.009 ms | 0.6 ms |
| Opening the form | 0.080 ms | 0.7 ms |
| A live change | 0.241 ms | 1.6 ms |
| Drawing a player already read | 0.097 ms | 0.6 ms |

The limit is 5 ms.

**Size**, gzip: script 72.9 KB, styles 6.7 KB, together 80 KB of the 150 KB allowed. The two fonts are another 187 KB and do not compress, so with them it is 266 KB. Deck does not compress what it serves, and I found nothing in Crab that does: a proxy in front must.

## What was shown

- Two people at once in one worker, each waiting in the middle of the other: rows, persons and values never cross, and the test checks that the requests did overlap.
- Unknown fields, fields that are not live, unknown keys in the request and wrong types are refused with 422. A block's id is not accepted at all yet, since nothing loads by id in this step; one that is sent is refused as an unknown key.
- Another site's request, another host name and another address are refused. A script from the same origin that is not Deck's did not run in Chromium.
- 112 PHP tests and 25 interface tests. Tide: 246, on SQLite only.

## Where I left the design or the plan

**The protocol**

1. `GET /api/p/{page}` is new. The plan had no address for a page that is not a row's.
2. A value may be `null`, and its block then has the `placeholder`.
3. A live change sends `changed` (all live fields since the last answer used), `byHand` and `turn`. Sending every unanswered change is what makes a lost answer harmless.
4. The form's state carries `switches`: PHP works out what each live yes-or-no field would show and require, so the browser can do it at once although the rule is a PHP closure.

**The PHP**

5. `$state->byHand('slug')` is new. The design's example writes the slug over what the person typed; nothing in it could say "until changed by hand".
6. Resources and pages are given to the plugin: `new DeckPlugin([Players::class, News::class])`. The design did not say where they are listed. The order is the menu's.
7. The design and the plan have different `Access`. I built the plan's, with `Person` a small final class of `id` and `name`.
8. Icons are eight named marks drawn as characters, since the shared look has no icons.
9. `mono()` hardly shows, as the whole look is monospaced.
10. A choice or a switch asks at once; only typing waits 250 ms.
11. A select drops a value that is no longer offered, in PHP and in the browser.
12. Options asked once, such as `label()`, cannot take the form's `State`: refused at start, as they would show an old value.
13. A block whose `visible()` asks only about the person is not sent at all when false. One that also asks the `State` is sent hidden, with its label, so a secret label must not depend on both.
14. A `Page` takes only layouts for now: a value needs a row, and a page has none.

**Other**

15. `json` in Tide's description means "an array read by a cast". Tide's tests forbid naming the framework's `Json`, so a list kept as commas counts too, and `#[Json]` on a `mixed` property does not. `cast` gives the exact class.
16. Composer asks for Tide `^0.3.4`, the release after this one, and the path repository claims that version.
17. The shared css and fonts are copied into `ui/design` and committed, so a build does not need `../design`. Deck turns off its rule for the date field's icon, which came out dark on dark; that belongs in `design/`.

## Not finished, or not checked

- **CI.** The interface job passes. The PHP jobs stop at `Class "Crab\Tide\Description" not found`, because CI takes Tide's `main`. The tests pass here on 8.4; 8.5 and 8.6 have not run.
- **With an `Access` bound, everyone gets 401**: signing in is step 1.
- `unique()` from the design's form is not there; it needs the database and belongs with saving.
- Until there are lists, Players asks for a key and News opens its form.
- Not tried: a real phone, a screen reader, Firefox or Safari, a slow or lossy real network.
- `Table`, `Related`, `Stats` and `Chart` are only a type and a placeholder, as asked.

## What I would change in the design now

1. Put `byHand()` in the "Forms" example, and settle one `Access`.
2. Name what closures get by name. `fn (array $users, ...)` in `Computed` cannot be matched: nothing says the rows are called `$users`. I suggest `$rows` everywhere, as `$value` is now.
3. Say that `set()` does not run the other field's own `live()`. It does not now, as in Filament.
4. Say how a row and a resource are titled. Now it is the class's name and the key: "Player 3".
5. Warn when a closure reads a field that is not `live()`: it then never updates, and nothing says so. `State` could notice this in debug.
6. Decide whether the limit of 150 KB counts the fonts, and who compresses.
