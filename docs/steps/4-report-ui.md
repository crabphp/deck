# Step 4: report of the interface

2026-12-22. Everything in deck-ui's part is built and was used against the real demo.

## What is there

- **Charts**, drawn as SVG without a library: lines and bars, stacked also below nothing, gaps, round numbers with the unit, one point or 400. What is pointed at, or gone to with the arrow keys, is written out for all series at once. The legend hides a series and brings one out. Every chart can be shown as a table.
- **Colours** for eight series, checked by a script against the usual kinds of colour-blindness, for light and dark; from the ninth on a line is broken. Green and red with a meaning have shades of their own that are told apart too.
- **Numbers** in one card, with their words, icon, small chart and link.
- **Pages.** The filters are in the address and stay in reach while reading. Parts stand two beside each other, and one that would be alone takes the line. Each is asked for 400 px before it is seen. Its height is remembered in the browser, so on a second visit nothing moves.
- **`every`** brings a part up to date without a sign of it. It waits while the tab is hidden or the part is far away. When it fails, the old numbers stay and a mark says that they are old.
- **Anchors** hold a part at the top while those around it still load.
- **Printing** with `Ctrl`/`Cmd`+`P` waits until all parts are there.
- **Dates** in fields are written as in the lists, typed in any way that has one meaning, or chosen in a calendar of the panel's own.
- **Cutting a picture**: free or in a fixed shape, turning, by keyboard too. A fixed shape is asked for before sending, a free one is offered after. It can be cut again from the whole picture until the form is saved.
- **Filters that search**, Markdown on a page, `Radio::inline()`.
- **Hugeicons** everywhere. The interface has 33 of its own in the build, each imported by itself; what PHP names is drawn from the paths it sends.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| Script and styles, gzip | 126 KB | 150 KB |
| A page's filter to new numbers in view | at most 47 ms; at once when seen before | |
| The menu to Growth with its first charts | median 57 ms, slowest 108 | |
| The pointer to what is written beside it | median 17 ms, slowest 23, the frame included | |
| Things that moved while Growth loaded, second visit | none | none |
| Sideways scrolling of the page at 390 px, and at 320 px with example data | none | none |

20 times each, the pointer 60 times; demo on this machine, headless Chromium, no network added. The movement was measured on a page of 21 parts with example data; on a first visit parts moved a little, at most 0.037 in Chromium's measure.

## How it was checked

- 123 interface tests, on the JSON of the PHP tests.
- With example data made to be hard: slow parts, one that fails, no values, one value, 400, twelve series, a session that ends while a filter changes, a filter that does not exist.
- With the real demo: both pages, their filters and links, Refresh, a ban in the list on Growth, a release changed in the Catalogue, a box cut to 3 by 4 and cut again after saving, a date in the News in the zone of the panel, games by player, and `support`, who is told that there is no Growth.
- Looked at in light and dark, at 1440, 1024 and 390 px.
- axe on Home and Growth at two sizes, a News page, Players, the calendar and the cutting: nothing found after the last of the faults below was mended.
- Firefox: Growth, hints, the calendar, cutting, anchors.

## Found by using it, and mended

1. A table beside another became a column of cards, although its few numbers fit. It is a table now wherever its columns have room, also on a phone. Growth became a third shorter.
2. A chart beside a much higher part stood at its bottom, under a large hole.
3. A part that failed was drawn faint, like old numbers.
4. Only what had been scrolled to was printed.
5. A link in Markdown was told from the words around it by its colour alone.

## Decided on the way

1. **No second axis.** Two of Rebit's charts have one; they become two charts beside each other on the same days.
2. **An axis begins at nothing** unless `min()` says otherwise. Then a line has no wash under it, as that would say something about amounts.
3. **A sum of a stack** is written only when it is plain how: not for "1 h 30 min".
4. **A date that cannot be read stays as it was typed**, with a word about it, and is never guessed at. Of `5/4/2026` the day is first.
5. **The first day of a week is Monday.**
6. A chart's own filter is not in the address, like a list's inside a page, but is found again after going back.

## Not checked, or not good yet

- Safari, a real phone, a real screen reader, a slow real network.
- From the browser's own menu a page is printed as far as it was loaded; the second time it is whole.
- A picture on another site, such as a disk without this address, is shown but cannot be cut again: it has to be chosen anew.
- GIF, AVIF and SVG are sent as they are, also where a shape is asked for.
