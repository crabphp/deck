# Steps 2 and 3: report of the PHP

2026-12-22. All seven points of deck-php's part are built, tested, and were used through the interface.

```sh
php demo/cua demo:fill && php demo/cua start     # http://127.0.0.1:8099/admin
```

**The demo's tables changed.** The server on 8099 has the old ones: stop it, run both commands, and start it again. I left it alone.

## What to try

- As `admin`: ban player 1, then ban several at once, one of them on Pro and without a reason. Choose games and "Find boxart". Edit something in the Catalogue with its releases, box and tags. Write news with a cover.
- As `support`: reply to a ticket. There is no ban.

## What is there

- **Tide**, on its `main`: a relation tells its keys, and `builder()` and `models()` are public. Deck uses nothing internal of Tide. No release.
- **Actions** on rows, many rows, a table's head, a row's page and a section of it, with forms, confirmations and links.
- **Saving** with rules, only the fields that changed, repeated rows, links, and files, all in one transaction.
- **Queued actions**, a job for each row, told to whoever began them.
- **`Changed`**, dispatched for each change, for a log.
- **Links** are `Players::to($id)` everywhere. A related list leaves out whose its rows are. A misspelt `query()`, `title()`, `badge()` or `saving()` stops the server from starting.

## What was shown

349 tests on SQLite; those of lists, actions and saving also on MySQL, by PDO and by Crab's own driver. CI's PHP jobs pass on 8.4, 8.5 and 8.6.

- Every kind of action and save as nobody, from another site, as `support` and as `admin`. Who may not is answered as if it were not there, and nothing changes.
- A row outside `query()`, another owner's row in a related list, another entry's release in a repeater, hidden and unknown fields: refused, nothing written.
- `visible()` that became false after the dialog was opened: 409, not done.
- The same press twice, one after the other and at the same moment: done once, answered twice.
- A script named `.png`, an SVG, an empty file, one too large, one of 60,000 pixels, another person's, and one sent for another field: refused.
- A failure after the row, its releases and its file were written: the row, the releases and the old file are as before, no new file is left, and the same press goes through afterwards.
- A job given twice runs once. One whose worker died says that it may be half done.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| What Deck adds to a request, median | at most 1.7 ms | 5 ms |
| Queries of a demo list, beside the one for the session | 2 to 4 | 5 |
| Saving one field of an entry | 0.4 ms, 4 queries | |
| The same with 2 releases and tags | 0.7 ms, 11 queries | |
| An action on a row | 0.3 ms | |
| Last key to slug, with 0, 100 and 300 ms added | 270, 370, 569 ms | |

SQLite, 300 times each in one process without a socket (`tools/measure-requests.php`). The last line is of a browser, 30 times each.

## Where I left the step or the design

1. **A press has a name.** The browser sends `once`, and the answer is kept for an hour in the application's cache. With more than one machine that cache must be shared.
2. **`Failed` is thrown, not returned**, so that it also undoes a save.
3. **`may()` is asked without a row first**, for whether an action is there at all. An application that answers false then never shows it.
4. **A repeater's fields are the same in all rows:** none is live, none comes and goes, and it holds no file, no repeater and no select of many.
5. **Rows in a repeater cannot be put in order.** Rebit's cannot either.
6. **`max()` of an upload is checked against `server.max_body`** when the server starts. Crab's own default is 1 MB.
7. **One upload field holds one file.** Rebit has no other.
8. **Two migrations**, one new. `deck:install` is run again after an update.
9. **A demo has a folder of its own** with `DEMO_STORAGE`, so two can run beside each other.
10. Changes to the protocol are at the end of `2-doing.md`.

## What is not good yet

- **Two people who edit the same repeater at once:** the last one to save decides which rows there are, and a row the other added meanwhile is deleted.
- **The Markdown preview is a small writer of its own**, not a whole CommonMark. It may differ from Rebit's client in rare cases.
- A file that nobody saved is cleared when the next one is sent, not by the clock.
- An action over many rows without `queued()` does all of them in the request.

## Not checked

- Uploads to S3 or R2; only a local disk and one in memory.
- The queue on Redis.
- MariaDB, and MySQL older than 8.4.

## For you to decide

Rebit needs these, and the design does not have them, so I added none:

1. **Showing Markdown.** `Text::make('body')->markdown()`, as Rebit's news page does. The writer is there already. Now the page shows the marks, `**bold**`. I would add it.
2. **A label of two values in a select.** Seven players are called "Ada Abe". The demo chooses by email instead.
3. **A filter that searches.** It offers at most 500 rows, and Rebit filters by user among thousands.
4. **A time zone for the panel.** Rebit shows its dates in Asia/Ho_Chi_Minh, and Deck in the application's zone.

## Rebit's admin in Deck

**Actions**

| In Filament | In Deck |
| --- | --- |
| Users: ban, unban | `Action` with `danger()`, `confirm()`, `schema()`, `visible()`, `run()`, `done()`; the demo has both |
| Users: open as user | `LinkAction::make('impersonate')->url(...)->newTab()->quiet()` |
| Users: clear games cache | `Action` with `confirm()`; on the user's page, as an edit form has no actions beside it |
| Tickets: reply, with the conversation above it | `Action` with `schema(Note::make(fn (SupportTicket $ticket) => ...), Textarea::make('content')->required())` |
| Tickets: close, reopen | `Action` |
| Content reports: remove, dismiss | `Action` with `Textarea::make('note')->max(2000)`; the reviewer is the `Person` |
| Pokémon profiles: reparse | `Action`; "no save to reparse" is a `Failed`, the rest `Done::saying()` |
| Games: download ROM | `LinkAction` with `enabled(fn (Game $game) => $game->hasRom())` |
| Games: find boxart, find title, for many | `Action` with `queued()` in `bulkActions()` |
| News: preview in client. Rooms: view replay | `LinkAction` with `newTab()`, and `visible()` |
| Saves of a game: download, delete, delete many | `LinkAction`, `DeleteAction::make()->quiet()`, `bulkActions(DeleteAction::make())` |
| Saves of a game: create, with a file | `CreateAction::make()->schema(..., Upload::make('file')->required())->run(StoreSave::class)`, given the `Game`, `Data` and its `File` |
| Cheats: delete | `DeleteAction::make()->quiet()` |
| View, edit, create, delete, delete many, everywhere | `ViewAction`, `EditAction`, `CreateAction`, `DeleteAction`; most are there by `$can` |
| Growth: refresh | Step 4, with actions on a page |

**Forms**

| In Filament | In Deck |
| --- | --- |
| Users | `TextInput` with `required` `max` `email` `unique`, `Select`, `DateTimePicker` |
| Games | The same, `numeric()` by the property's type, and `Upload::make('boxart_image')->images()->disk('cloud')->folder('boxarts')` |
| Game libraries: hashes, one field a row | `Repeater::make('hashes')->schema(TextInput::make('hash')->required()->max(64))` |
| Game libraries: choice of system | `Radio`; it stands one under another, not in a line |
| Game libraries: cutting the picture | **Missing.** Nothing in the browser edits a picture |
| Pokémon games: releases | `Repeater::make('releases')` with `clean()`, `regex()`, `unique()`, `url()`, `min(1)`, `columns(3)` |
| Pokémon games: a slug of letters, dashes and underscores | `regex('^[\w-]+$')` |
| Pokémon games, news: files of the media library | `Upload` with `store()` and `current()` |
| News: title that writes the slug, date that shows | `live()`, `State::byHand()`, `visible()` and `required()` with the `State` |
| News: Markdown | `MarkdownEditor` |
| News: the author | `saving()` |

**Filters**

| In Filament | In Deck |
| --- | --- |
| Values, enums, with a default | `SelectFilter`, with `options()` and `default()` |
| News by status, battles by game | `SelectFilter` with `query()` |
| Banned, hidden, processed | `YesNoFilter` |
| Without boxart | `ToggleFilter` with `query()` |
| By user, host, winner, loser, Pokémon game | `SelectFilter::make('user.name')`; **missing:** searching among more than 500, and a label of several values |

**Blocks and tables**

| In Filament | In Deck |
| --- | --- |
| Main column and side column | `Section` and `Aside` |
| Headline, key figures | `Text` with `big()` |
| Technical details, closed | `Section` with `closed()` and `columns(4)` |
| Text, badge, link, copy, code font, ago, size | `Text` with `badge` `link` `copyable` `mono` `since` `fileSize` |
| Yes or no, pictures, JSON | `Icon` with `yesNo()`, `Image`, `Code` |
| A picture in place of a missing avatar | `placeholder()`, in words only |
| Values worked out in PHP, and settings inside JSON | `Computed`, or `format()` |
| Files, chunks, participants, a ticket's conversation | `Table::make()->rows(...)` |
| A line under a section's title | `Note` in the section |
| Lists on a page: games, replays, subscriptions, comments, cheats, saves, screenshots | `Related`, with `query()` for replays |
| Two resources of one model, a row that opens another's page | `query()`, and `rowLink(fn (User $user) => Users::to($user->id))` |
| Sorting users by storage and last activity | `Computed` with `sortBy()` |
| Rendered Markdown | **Missing**, see above |
| Dates in another time zone | `format()` on each; no setting for all |
| Dashboard, Growth, Recap: numbers, charts, tables on a page | Step 4 |
