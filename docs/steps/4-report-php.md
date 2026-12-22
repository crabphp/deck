# Step 4: report of the PHP

2026-12-22. All six points of deck-php's part are built, tested, and were used through the merged interface. So is the owner's decision on icons.

```sh
php demo/cua demo:fill && php demo/cua start     # http://127.0.0.1:8099/admin
```

**The demo's tables have new indexes.** The server on 8099 has the old code and tables: stop it, run both commands. I left it alone.

## What to try

- **Growth**, as `admin`: change the period, then the days of one chart; follow a link under "What to do next"; "Count all periods" goes on in the queue.
- **Catalogue**: open one entry in two windows, add a release in one and change another in the other. Both are kept.
- **Games**: the filter "Player" searches 2,000 people by name and address.
- Dates are shown and written as in Asia/Ho_Chi_Minh, and kept in UTC.

## What is there

- **Pages** with filters, actions, a sentence, layouts, values, `Stats`, `Chart`, tables of PHP rows and a resource's own list. The first page or resource given to `DeckPlugin` is where people arrive.
- **Parts** are asked for one by one, only by whom `visible()` allows, with `every()`, `wide()`, `anchor()` and `height()`. `Stats` and `Chart` stand on a row's page too.
- **What Rebit lacked**, all of it: Markdown, `optionLabel()` and searching in filters, `deck.zone` and `zone()`, `Image::fallback()`, `Section::text()`, `Radio::inline()`, `Upload::cut()`, safe repeaters, `deck:clean`.
- **Icons**: any of Hugeicons' free set by its name. A wrong name stops the start and offers the closest.
- **[from-filament.md](../from-filament.md)**: what is written how.

## Icons

| | |
| --- | --- |
| In the repository | one file, 6,803 names, 4.1 MB, 1.3 MB compressed |
| Read at the start | only the icons that are named: 23 in the demo, 2 ms |
| In the panel's answer for `admin` | 9.3 KB, 3.6 KB compressed |

- 689 of the names are second names that the package has, such as `home` for `home-01`.
- An icon that only a closure names comes with the answer that names it.
- Every line has one width, so some 20 icons with a thicker dot look slightly lighter than in the set.

## Large tables

MySQL 8.4 in a container with 1 GB and MySQL's own settings: 100,000 players, 1,000,000 games, 3,000,000 saves. The container is removed. `tools/measure-large.php` measures it again.

| | ms |
| --- | --- |
| Players, games, saves, just opened | 21, 7, 5 |
| Any order with an index, either way | at most 21 |
| The page after it | at most 80 |
| The query of a page in the middle of the list | under 1 |
| Games of one system | 16 |

**No query of Deck's had to be mended for an order with an index.** Slow were:

| | ms | Why |
| --- | --- | --- |
| Games by size or last played | 2,300 to over 3,000 | No index: all rows are read and sorted |
| Games by their player's name | 2,300 to 2,700 | The name is in another table |
| Games by number of saves, saves by anything but the key | over 3,000 | Counted or read for every row |
| Players by number of games | 400 | The same, of fewer rows |
| Players by storage | over 8,000 | The demo's own `sortBy()` adds up all games |
| Players without games | 5,800 | Two queries that read all games |
| Games searched for a word few or none have | over 3,000 | No index helps to look inside a text |

I gave up on a query after 3 seconds, or 8 for players. The cure is an index, a kept column, or not offering it; the guide says so.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| What Deck adds to a request, median | at most 2.0 ms | 5 ms |
| Queries of a demo list, beside the one for the session | 1 to 5 | 5 |
| A page of 13 parts, without them | 0.2 ms | |
| One part, when its report is kept | 0.1 to 0.7 ms | |

SQLite, 300 times each in one process without a socket.

## What was shown

422 tests on SQLite, and those of lists, actions, saving and the demo's report also on MySQL by both drivers. CI was green on 8.4, 8.5 and 8.6 when the interface was merged.

- Every part of both pages in every period; as nobody, as one who may not, with unknown filters, parts and actions.
- A page's filter and a list's of the same name never touch.
- A row that the page's filters leave out cannot be named in an action.
- Two who edit one repeater: nothing added or changed by the other is lost, a row deleted meanwhile is said at its place, and another entry's row stays out of reach.
- Markdown by both writers: no tag or address of the text runs.
- A page that asks again by itself signs nobody in for longer.
- In Chromium: 7 screens at 1440 px in light and 390 px in dark without an error, and ten things done by hand.

**CI was red for three pushes** by a class name that two test files shared. My quick check ran the files apart and did not see it; it loads them together now.

## Where I left the step or the design

1. **No second axis**, agreed with deck-ui. Rebit's two charts that have one become two charts each, on the same days.
2. **A chart for each currency** becomes one chart with a filter: a page is described once, and how many currencies there are is only known later.
3. **`report()`** gives one costly report to all closures of a part. Between parts it is shared by the application's cache, as each part is a request of its own. `demo/app/GrowthReport.php` shows it, with one caller working and the others waiting the first time.
4. **`state()` works in an infolist too**, as Rebit uses it 42 times. A table refuses it, since it would ask once a row.
5. **A page's filters are not given to `run()`**, whose `Data` is its form's. They are given to `label()`, `visible()` and `url()`.
6. **Only a chart has a filter of its own**, as the step says. The design says any part.
7. **Repeaters write only what changed in a row**, more than was asked: otherwise one would undo what the other did in the same row.
8. **A column that adds a second line under a value** is not there. It is a column of its own.
9. Changes to the protocol are at the end of `4-reports.md`.

## Not checked

- Rebit's own pages: they are matched on paper, not yet written.
- MariaDB, and MySQL older than 8.4. Uploads to S3 or R2. The queue on Redis.
- The demo's report on the large tables.

## For you to decide

1. **A table made from the model offers every column to sort by.** On 3,000,000 saves most of these take over 3 seconds. I suggest a line in the guide, as now: a large table names its columns.
2. **Flags of a user**, several badges in one place, are several `Text`s, each with `visible()`. If you want them in one row, that is a new option.

## Rebit's admin in Deck

Nothing is missing. Four things are written otherwise, and are marked.

**Pages, widgets and reports**

| In Filament | In Deck |
| --- | --- |
| Dashboard, two columns | A `Page`, first in `DeckPlugin` |
| GrowthOverview, each minute | `Stats` with `text()`, `mark()`, `trend()`, `color()` and `every(60)` |
| UserSignupsChart, with its days | `Chart::bar()` with `filters()` |
| GameplayActivityChart: hours by system, and players on a second axis | **Otherwise:** a stacked `Chart::bar()` and a `Chart::line()` beside it |
| LibrarySystemsChart | `Chart::bar()`, in one colour |
| MediaStorageStats, MediaStorageCategories, LargestMediaFiles | `Stats`, and `Table::make()->rows()` with `text()` and `every(60)` |
| MediaStorageDailyChart | `Chart::bar()->fileSize()` |
| Growth: period, "Pro only", Refresh, anchors | `filters()`, `actions()`, `anchor()` |
| Money, and its details by platform and product | `Stats` with `against()` and `unit()`; a `Section` with a `Stats` for each |
| MrrTrend | `Chart::line()->unit('USD')->min(0)` |
| RevenueTrend, two axes | **Otherwise:** active Pro as a line, new and lost as bars beside it |
| WeeklyRevenueCharts, one for each currency | **Otherwise:** one chart with a filter for the currency |
| SignupFunnel, RetentionCohorts | `Chart::bar()`; `Chart::line()` with nulls as gaps, `min(0)->max(100)`, a title by `label()` |
| PurchaseTiming | `Stats` |
| The 15 tables: who pays, features, games, systems, platforms, versions, countries, funnel, retention, purchases, churn, triggers | `Table::make()->rows()` with `text()` and `empty()` |
| A second line in some of their cells | **Otherwise:** a column of its own |
| Focus list | `Table` whose `link()` leads to `#money` |
| Recap: numbers, and a list of players by four computed dates | `Stats`, and `Related` with `query()`, `table()` and `Computed` with `sortBy()`; written out in the guide |

**Resources**

| In Filament | In Deck |
| --- | --- |
| Actions, on rows, many, heads, pages | As in the report of steps 2 and 3, and on pages now |
| Forms of users, games, news | As there |
| Game libraries: systems in a line, a cut picture, hashes | `Radio::inline()`, `Upload::cut()`, `Repeater` with one field |
| Filters by user, host, winner, loser | `SelectFilter::make('host.username')->optionLabel(...)`, searched among any number |
| Rendered Markdown | `Text::markdown()` |
| Dates in Asia/Ho_Chi_Minh | `deck.zone` |
| An avatar in place of a missing one | `Image::fallback()` |
| A sentence under a section's title | `Section::text()` |
| Values worked out in PHP | `state()` on a page, `Computed` in a table |
| All else | As in the report of steps 2 and 3 |
