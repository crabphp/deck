# Step 1: report of the interface

2026-12-22. Everything in deck-ui's part is built and was used against the real demo.

## What is there

- **The look.** The terminal's design is gone, with its two fonts. In its place: the system's font, a sidebar of 240 px with groups, marks and numbers, white cards on light grey, one amber accent, tinted badges, real switches and selects. All colours are written once for light and dark in `ui/src/css/tokens.css`. Deck has 20 marks to choose from and 10 of its own, drawn for it.
- **Lists.** Search, sorting by the heads, filters, columns to show and hide, next and previous. All but the columns is in the address; the columns are kept in the browser. A row is one link over its whole width. With less than 600 px of room, rows are cards and the order is a choice of its own.
- **Lists inside a screen** are asked for when they come near to being seen.
- **Going back** leads to the same page of the list, scrolled to where it was, with the focus on the row one left by. After loading the page again too.
- **Signing in.** A page of its own that then leads to where one wanted to go. When a session ends in the middle, the sign-in stands over what was open: text in a form is kept and the refused questions are asked again. Another person starts with nothing of the one before.
- **By keyboard and by ear.** `/` goes to the search, Escape empties it, a table says its order, a list says how many rows it shows.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| Script and styles, gzip | 88 KB, and no fonts any more | 150 KB |
| Last key of a search to its rows | median 312 ms, slowest 342; 250 of it is the pause | |
| A click on a head to its rows | median 19 ms, slowest 41 | |
| A click on a player to the page | median 34 ms, slowest 54 | |
| Sideways scrolling of the page at 390 px | none on any screen | none |

20 times each, demo on this machine, headless Chromium, 2,000 players, nothing added for a network.

## How it was checked

- 47 interface tests, on the JSON that the PHP tests write.
- In Chromium with the real demo: every sortable head of the five lists both ways, three pages on and back, odd searches (`%`, `_`, `'; drop`, 山田, 🎮), eight wrong addresses, both people, signing out and pressing back.
- Every screen looked at in light and dark, at 1440, 1024 and 390 px, with the demo's odd rows.
- axe found nothing on the demo's screens after two small faults were mended.
- Firefox: hints, menus, rows, going back and the drawer, with example data.

## Decided on the way

1. **Next and previous, not "Load more".** An address then holds one page, so it can be sent, and going back is exact. Cursors only lead forward, so the way back is kept in the browser's history. A list opened in its middle from a link offers "First page" instead of "Previous".
2. **A filter is choice and chip in one.** Set, it turns amber, says to what, and has a cross. A bar of choices with a row of chips under it said everything twice.
3. **A list inside a screen is not in the address**, which is the screen's. Its setting is kept in the history, so going back finds it, but a link that is sent shows it as it is at first.
4. **A part of five rows or fewer has no search or filters**, unless one is set.
5. **The numbers in the menu** are asked for again while moving about, at most every 30 seconds.
6. On a phone a card leaves out what is empty.

No change was made to the protocol beyond those agreed and written in `1-looking.md`.

## Not checked, or not good yet

- **Safari.** WebKit does not start on this machine. The interface needs a browser of 2024 or later.
- A real phone, a real screen reader, and a slow or lossy network.
- **The built files are listed once in a worker**, so after a build the server must be started again.
- A wide table at 1024 px scrolls within itself, and only the cut-off column shows that it does.
- With another person signing in after a session ended, what was open is told apart by the person's name only, as the protocol has no id. Two people of one name would see what the other left open until they move on.
- Nothing in the News list leads to the form for a new post; that is step 2.

## For the design

1. Send the person's `id` with their name, for the reason above.
2. A related list shows the column of the row it stands on: a game's saves each name the game. Deck could leave it out by itself.
3. When a name is `big()` in an infolist and also the title, it stands on the page twice.
