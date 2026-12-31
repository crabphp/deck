# Changelog

## 0.2.0 — 2027-01-01

A new interface, and what PHP can say for it. There is no migration, and everything an application wrote for 0.1 goes on as it is: what is new below is said by you or left out. As this is a new minor version, a constraint of `^0.1` does not take it; write `^0.2`. See [Updating from 0.1](#updating-from-01).

**What every panel has at once**

- **A frame** with a sidebar that can be only its icons, a breadcrumb, light, dark or the system's theme, and Inter as the letters, sent by the panel itself.
- **Search over everything**, Ctrl K or ⌘ K: the rows of every list this person may see, screens, and new rows for whoever may make them.
- **Lists** of rows 42 px high, or 34 or 56 as someone likes them, with heads that stay in sight, filters as pills with how many rows each choice leaves, columns to show and hide, and settings that are kept as views of one's own.
- **A look at a row** beside its list, with all of its page in it: J and K go through the rows, E edits, Escape closes. It is in the address, `?open=7`. The whole page is there as before.
- **Forms** with what will change beside them, a bar that says what is not saved, and Ctrl S or ⌘ S.
- **On a phone** the menu at the bottom, a row a line, and filters and order in one sheet.

**What PHP can say**

- Tables: `views(View::make('Paying')->filter('plan', ['plus', 'pro']))`, `summary()`, `exportable()`, `cards()` and `opensPage()`.
- Values: `under()`, `picture()`, `tag()` and `iconColor()`, and `since(short: true)`.
- Filters: `SelectFilter::multiple()`.
- A row's page: `picture()`, `under()` and `marks()` of an `Infolist`, `Section::facts()`, `Talk` with its `Message`s, and `Action::open()`, whose form stands open at the foot.
- Forms: `Radio::cards()` and `icons()`.
- Reports: `Stat::chart()`, `lessIsBetter()`, `Chart::rank()`, `share()` and `heat()`, `lines()`, and `span()` and `more()` of any part.
- `Person::$picture`, and `Resource::$inSearch`.

**What is not as it was**

- Rows open beside the list, where they lead to their own page. `$table->opensPage()` has them open it at once.
- The search over everything looks through each resource in the menu. `public bool $inSearch = false` leaves out one whose table is too large for that.
- What is `gray`, such as `badge()` without a colour, is plain words and no pill, so that what matters stands out.
- `Stat::against()` is red where it is less, and was amber. Of what is better when it is less, say `lessIsBetter()`.
- `unit('$')`, and of £, € and ¥, stands before the number: `$12.50`.
- Of a list's row, actions with words are in its menu where others stand open as marks.
- `Access::may()` is asked for `"export"` for tables that are `exportable()`, and only for those.

### Updating from 0.1

1. `composer require crabphp/deck:^0.2`, and restart the application. The built interface is part of the package: there is nothing to publish, no migration and no Node to install.
2. Look at each list on a wide window and on a phone. Where the name of a row is not its first column of words, put it there, and give it what tells rows apart with `under()`.
3. If your `Access::may()` lets everyone do what it does not know by name, say who may `"export"` before you make a table `exportable()`.
4. A proxy or a policy of your own in front of the panel has to let it load fonts from itself: `font-src 'self'`, as the panel's own policy does.

## 0.1.2 — 2027-01-01

The interface only: nothing an application writes changes, and there is no migration.

- **Fields, checkboxes, switches and filters** have an edge of their own that is seen at 3:1 or more in both themes, also under the mouse.
- **Lists on a phone** show their rows sooner. The button for a new row stands beside the title where there is room, and the filters are one line that is scrolled sideways, those that are set first, with the order beside it.
- **A row's page has one main button**: the first action without a colour that goes on with the row, such as Reply or Edit. `color('gray')` keeps one plain. Pages of your own have none, as before. An action that is the main one is never put away in the menu.
- **Fields of one line** are at most 640 px wide. Long texts, Markdown, files and rows of fields take the whole width, as before.
- The last row of a table without a foot keeps within the round corners of its card.

## 0.1.1 — 2026-12-24

- **`deck.stays`** keeps who is signed in when the browser is closed, for as long as `deck.session` says. It is off unless set: the cookie then ends with the browser, as before.

## 0.1.0 — 2026-12-23

The first release. It runs on `crabphp/framework` 0.7.9 and `crabphp/tide` 0.3.4 or newer.

- **Resources** over Tide models: a table, a form and an infolist, each with fields of its own; search, filters, sorts and pages; relations; pages and reports of your own.
- **Actions** on rows, on many at once and on the page, with forms, and in the queue with `queued()`. One that may be done twice is tried again with `queued(tries: 3)`.
- **Access** is a class of yours: who signs in, what each may do, and with `rows()` which rows each sees, which is part of every query and count.
- **Two people at once:** who saves a field that another changed meanwhile is shown both and decides. What one person began is never sent as the next who signs in.
- **Files** are noted before they are stored, so that a server that is killed leaves none that no row names.
- Pictures in Markdown are shown only from the sites that `deck.images` names.
