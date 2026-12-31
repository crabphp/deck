<?php

declare(strict_types=1);

namespace Crab\Deck\Protocol;

use Crab\Deck\Color;

/**
 * Everything the server and the interface say to one another, described
 * once. The types of the interface are written from it, and the tests hold
 * what PHP really sends to it, so neither side can drift from the other.
 *
 * A shape is its fields, each with a type written as TypeScript writes it; a
 * name that ends in "?" may be left out. A block's shape is under what it "is".
 *
 * @internal
 */
final class Protocol
{
    private const array VALUES = [
        'Value' => [
            'A value of a row, already written the way it is shown.',
            [
                'text' => 'string',
                'badge?' => 'Color',
                'color?' => 'Color',
                'icon?' => 'Mark',
                'link?' => 'string',
                'tip?' => 'string',
                'copy?' => 'string',
                'image?' => 'string',
                'code?' => '"json" | "text"',
                // Markdown as HTML, of a text on a page and never in a list. PHP made every tag of it; "text" is what was written.
                'html?' => 'string',
                // The colour of the icon alone, where the words keep theirs.
                'ink?' => 'Color',
                // In a list: a smaller line under it, a short word beside it, and the address of a picture before it.
                'under?' => 'string',
                'tag?' => 'string',
                'picture?' => 'string',
            ],
        ],
        'Option' => [
            'One choice of a select. "text" is a few words about it, and "ink" the colour of its icon.',
            ['value' => 'string', 'label' => 'string', 'text?' => 'string', 'icon?' => 'Mark', 'ink?' => 'Color'],
        ],
    ];

    private const array SHOWS = [
        'name' => 'string',
        'label' => 'string',
        'help?' => 'string',
        'value' => 'Value | null',
        'placeholder?' => 'string',
    ];

    private const array INPUTS = [
        'id' => 'string',
        'name' => 'string',
        'label' => 'string',
        'help?' => 'string',
        'live?' => 'boolean',
    ];

    /**
     * Which form or action is meant. The server writes it into what it sends, and the browser sends it back as it is.
     */
    private const array PLACE = [
        // The one or the other: what a resource has, and what a page has that is about no row. An action of such a page is asked
        // for with page, action and at=page, and has no key.
        'resource?' => 'string',
        'page?' => 'string',
        // The row it is about; for a new row, a header or several rows there is none.
        'key?' => 'string',
        // An action's name and where it stands; without them it is the form of the resource itself.
        'action?' => 'string',
        'at?' => 'At',
        // In a list inside a row's page: that row's key, and the list's id. The resource is then the page's. In a list on a page
        // that is about no row there is the page and the list's id, and no owner.
        'owner?' => 'string',
        'part?' => 'string',
        // What the page is narrowed by, name by name, when it is about no row. In an address it is written on[name].
        'on?' => 'Record<string, string>',
    ];

    /**
     * What loads later has only its place on the page, its title and its shape.
     */
    private const array LATER = [
        'id' => 'string',
        'title' => 'string',
        // As wide as the page, where others stand beside one another.
        'wide?' => 'true',
        // What a link to it names: "#money" on the page itself, "/p/growth#money" from elsewhere.
        'anchor?' => 'string',
        // Seconds after which it is asked for again, with the header "Deck-Again: 1", so that a page that is only left open does
        // not keep its person signed in.
        'every?' => 'number',
        // About how high it will be, in pixels; of a chart, how high its drawing is.
        'height?' => 'number',
        // How many twelfths of the page's width it takes, where there is room for several beside one another.
        'span?' => 'number',
        // Where there is more of it.
        'more?' => 'More',
    ];

    private const array BLOCKS = [
        'section' => [
            'id?' => 'string',
            'title?' => 'string',
            'text?' => 'string',
            'columns?' => 'number',
            'closed?' => 'boolean',
            // Its values are short, and stand in boxes beside one another.
            'facts?' => 'true',
            // Those of a row's page, asked for with at=page like those at its head. No two of a page have one name.
            'actions?' => 'Act[]',
            'in' => 'Block[]',
        ],
        'columns' => ['id?' => 'string', 'columns' => 'number', 'in' => 'Block[]'],
        'aside' => ['id?' => 'string', 'title?' => 'string', 'in' => 'Block[]'],
        'note' => ['id?' => 'string', 'text' => 'string', 'color?' => 'Color'],
        'text' => [...self::SHOWS, 'mono?' => 'boolean', 'big?' => 'boolean'],
        'image' => self::SHOWS,
        'icon' => self::SHOWS,
        'code' => self::SHOWS,
        'text-input' => [
            ...self::INPUTS,
            'placeholder?' => 'string',
            'type?' => '"email" | "url" | "number"',
            // Characters it takes at most.
            'max?' => 'number',
        ],
        'textarea' => [...self::INPUTS, 'placeholder?' => 'string', 'max?' => 'number'],
        // Text in Markdown. POST /api/preview says how it will look.
        'markdown' => [...self::INPUTS, 'placeholder?' => 'string', 'max?' => 'number'],
        // One that is "many" holds a list of values. What one with "search" offers is asked for with GET /api/options, and
        // the form's state.options has only what is chosen already.
        'select' => [
            ...self::INPUTS,
            'placeholder?' => 'string',
            'options?' => 'Option[]',
            'many?' => 'true',
            'search?' => 'true',
        ],
        // One that is "inline" has its choices beside one another, and one of "cards" each in a box of its own.
        'radio' => [...self::INPUTS, 'options' => 'Option[]', 'inline?' => 'true', 'cards?' => 'true'],
        'toggle' => self::INPUTS,
        'date' => self::INPUTS,
        'date-time' => [...self::INPUTS, 'zone' => 'string'],
        // One file. It holds a list of one id, of POST /api/files or of the form's files, or an empty one. "accept" has media
        // types as an <input> takes them, and "max" is in bytes. One that is "kept" can be replaced and not taken away.
        'upload' => [
            ...self::INPUTS,
            'accept?' => 'string[]',
            'image?' => 'true',
            'max' => 'number',
            'kept?' => 'true',
            // The picture can be cut before it is sent: freely, or only in this shape. What is sent is an ordinary file.
            'cut?' => 'true | Ratio',
        ],
        // Rows of fields. "in" is one row, whose fields have their own names, "sha1"; in an error they are found by the row's
        // place in what was sent, "releases.0.sha1", and in state.required and state.options without it, "releases.sha1",
        // since they are alike for all rows. One that is "simple" has one field, whose label is the repeater's own.
        'repeater' => [
            ...self::INPUTS,
            'in' => 'Block[]',
            'columns?' => 'number',
            'simple?' => 'true',
            'add' => 'string',
            'min?' => 'number',
            'max?' => 'number',
            // What a new row starts with.
            'start' => 'Record<string, FieldValue>',
        ],
        'table' => self::LATER,
        'related' => self::LATER,
        'stats' => self::LATER,
        'chart' => self::LATER,
        'talk' => self::LATER,
    ];

    private const array SCREENS = [
        'Panel' => [
            'GET /api/panel: what stands around every screen.',
            [
                'name' => 'string',
                'person' => 'Person',
                'menu' => 'MenuItem[]',
                // Those of every screen this person may see, but for what only a closure knows: that comes with its answer.
                'icons' => 'Record<string, Drawing>',
            ],
        ],
        'Drawing' => [
            'An icon as the data of paths on a square of 24: "line" is drawn 1.5 wide with round ends, "fill" is filled, and "odd" is filled by the even-odd rule, all in the colour of the text.',
            ['line?' => 'string', 'fill?' => 'string', 'odd?' => 'string'],
        ],
        'Person' => [
            'Whoever uses the panel. The id is how the application knows them, and no two have one.',
            ['id' => 'string', 'name' => 'string', 'picture?' => 'string'],
        ],
        'MenuItem' => [
            'A screen in the menu, and its address under the panel\'s. Items of one group follow one another. "new" is what making a row of it is called, for whoever may; its form is at "to" with "/new" after it.',
            [
                'label' => 'string',
                'to' => 'string',
                'group?' => 'string',
                'badge?' => 'string',
                'mark?' => 'Mark',
                'new?' => 'string',
            ],
        ],
        'More' => ['Where a part leads for the rest of it.', ['label' => 'string', 'link' => 'string']],
        'Found' => [
            'GET /api/search?q=: the rows of every list this person may see that have the words in what the list itself searches, a few of each. A list that has none is left out.',
            ['groups' => 'FoundGroup[]', 'icons?' => 'Record<string, Drawing>'],
        ],
        'FoundGroup' => [
            'What was found in one list. "to" is that list, and "more" is there when it has others.',
            ['label' => 'string', 'to' => 'string', 'mark?' => 'Mark', 'rows' => 'FoundRow[]', 'more?' => 'true'],
        ],
        'FoundRow' => [
            'A row that was found: what it is called, a few words more, and the screen it opens.',
            [
                'key' => 'string',
                'title' => 'string',
                'text?' => 'string',
                'picture?' => 'string',
                'to?' => 'string',
            ],
        ],
        'SignIn' => [
            'POST /api/session. It answers Panel; 422 when the two do not go together, and 429 after too many tries, both with words to show. DELETE /api/session answers 204. Every other address answers 401 to nobody.',
            ['name' => 'string', 'password' => 'string'],
        ],
        'List' => [
            'GET /api/r/{resource}, and GET /api/part for one inside a page. Both take q, sort, filter[name] and after.',
            [
                'title' => 'string',
                'text?' => 'string',
                // What can be searched, in words for the empty field; without it nothing can.
                'search?' => 'string',
                'columns' => 'Column[]',
                'filters' => 'Filter[]',
                // What the rows are in order of now, "-name" for the largest first; null when that is no column of the list.
                'sort' => 'string | null',
                // What can be done to a row, to several that are chosen, and to none.
                'actions' => 'Act[]',
                'bulk' => 'Act[]',
                'header' => 'Act[]',
                'rows' => 'Row[]',
                // What after= takes for the rows that follow; null at the end.
                'next' => 'string | null',
                'total?' => 'number',
                'empty?' => 'string',
                'icons?' => 'Record<string, Drawing>',
                // How many rows a page has at most.
                'per?' => 'number',
                // What one row is called.
                'one?' => 'string',
                // Sums of all the rows there are for what was asked, and not of this page alone.
                'summary?' => 'Sum[]',
                // Settings it is often wanted in, by a name.
                'views?' => 'View[]',
                // This person may take it away, with POST /api/export/{resource}.
                'export?' => 'true',
                // A row opens its whole page at once, and not a look at it beside the list.
                'whole?' => 'true',
                // Each row is a line of its own without heads, however much room there is.
                'cards?' => 'true',
            ],
        ],
        'Sum' => [
            'A number under a list, and what is counted: "5,739" "games".',
            ['value' => 'string', 'label' => 'string'],
        ],
        'View' => [
            'A setting of a list by a name. "query" is what the list is asked with, "filter[plan]=pro&sort=-name"; empty, it is the list as it is at first.',
            ['label' => 'string', 'query' => 'string'],
        ],
        'Counts' => [
            'GET /api/counts/{resource}: how many rows a list that says its total has in all, and in each of its views by their names. With "of" and the list\'s own q and filter[name] it is how many each option of that filter would leave, by their values, when it has a few.',
            ['all?' => 'number', 'views?' => 'Record<string, number>', 'options?' => 'Record<string, number>'],
        ],
        'Export' => [
            'POST /api/export/{resource}: answers the rows as a file of comma-separated values, those of these keys, or all there are for the list\'s q, sort and filters. "columns" names those that are wanted; without it all are.',
            [
                'q?' => 'string',
                'sort?' => 'string',
                'filter?' => 'Record<string, string>',
                'columns?' => 'string[]',
                'keys?' => 'string[]',
            ],
        ],
        'Column' => [
            'A column of a list. One that is "off" is hidden until asked for, and only a "toggleable" one may be hidden or shown.',
            [
                'name' => 'string',
                'label' => 'string',
                'is' => '"text" | "image" | "icon" | "code"',
                'help?' => 'string',
                'sortable?' => 'true',
                'end?' => 'true',
                'mono?' => 'true',
                'toggleable?' => 'true',
                'off?' => 'true',
            ],
        ],
        'Row' => [
            'A row of a list: a cell for each column, and the screen it opens, or a whole address, https://..., elsewhere. "can" names the list\'s actions this row has for this person, "off" those of them that are shown and cannot be used now, and "links" where those that are links lead.',
            [
                'key' => 'string',
                'to?' => 'string',
                'cells' => '(Value | null)[]',
                'can' => 'string[]',
                'off?' => 'string[]',
                'links?' => 'Record<string, string>',
            ],
        ],
        'Filter' => [
            'What a list can be narrowed by. Its value is what applies now, its default included: an option\'s, "1" for a toggle, "yes" or "no". Left out of the address the default applies, and sent empty, filter[name]=, nothing does.',
            [
                'is' => '"select" | "toggle" | "yes-no"',
                'name' => 'string',
                'label' => 'string',
                'options?' => 'Option[]',
                // There are too many to send: "options" has only what is chosen, and GET /api/options what there is.
                'search?' => 'true',
                // It always has a value, as what it is for needs one: it can be set otherwise, and not taken off.
                'kept?' => 'true',
                // Several may be chosen: the value is theirs with commas between, "plus,pro".
                'many?' => 'true',
                // What applies until something is chosen.
                'default?' => 'string',
                'value' => 'string | null',
            ],
        ],
        'Screen' => [
            'GET /api/p/{page}, /api/r/{resource}/{key}, /api/r/{resource}/new and /api/r/{resource}/{key}/edit: one screen.',
            [
                'title' => 'string',
                'text?' => 'string',
                // Only of a page that is about no row: what all of it is narrowed by. GET /api/p/{page} takes them as filter[name], as a
                // list does, and each part of the page is asked for with them as on[name].
                'filters?' => 'Filter[]',
                'blocks' => 'Block[]',
                'form?' => 'FormStart',
                'actions' => 'Act[]',
                'icons?' => 'Record<string, Drawing>',
                'head?' => 'Head',
            ],
        ],
        'Head' => [
            'What stands around a row\'s title: what one of its kind is called, its picture, a line under the title and a few marks.',
            [
                'one' => 'string',
                'key' => 'string',
                // The row's own title, where the screen has another, "Edit Ada".
                'title' => 'string',
                'picture?' => 'string',
                'under?' => 'Value',
                'marks?' => 'Value[]',
            ],
        ],
        'Talk' => [
            'The same for a block "talk": what was written to one another, the first first.',
            [
                'title' => 'string',
                'text?' => 'string',
                'messages' => 'Message[]',
                'empty?' => 'string',
                'icons?' => 'Record<string, Drawing>',
            ],
        ],
        'Message' => [
            'What someone wrote, and when in words; "tip" is the time itself. "ours" is one of whoever answers for the application.',
            [
                'who' => 'string',
                'text' => 'string',
                'at?' => 'string',
                'tip?' => 'string',
                'picture?' => 'string',
                'ours?' => 'true',
            ],
        ],
        'Stats' => [
            'GET /api/part?page=&id=, or ?resource=&key=&id= on a row\'s page, for a block "stats": some numbers. Every part of a page is asked for so. It takes the page\'s filters as on[name], and filter[name] is a filter of its own.',
            ['title' => 'string', 'text?' => 'string', 'stats' => 'Stat[]', 'icons?' => 'Record<string, Drawing>'],
        ],
        'Stat' => [
            'A number, written as it is shown, with some words under it and how it went lately.',
            [
                'label' => 'string',
                'value' => 'string',
                'text?' => 'string',
                'color?' => 'Color',
                'mark?' => 'Mark',
                'trend?' => 'number[]',
                'link?' => 'string',
                // Drawn under the numbers when this one is chosen.
                'chart?' => 'Chart',
            ],
        ],
        'Chart' => [
            'The same for a block "chart". Each series has a value for each label, or null where there is none. "min" and "max" are the ends of the axis when it is said where they are, and "unit" is what is counted. What is stacked may have values below nothing, which are stacked downwards. A "rank" is one bar for each label, the "share" of each label is its part of one bar, and in "heat" each series is a row of boxes, the darker the more.',
            [
                'title' => 'string',
                'text?' => 'string',
                'is' => '"line" | "bar" | "rank" | "share" | "heat"',
                'labels' => 'string[]',
                'series' => 'Series[]',
                'unit?' => 'string',
                'min?' => 'number',
                'max?' => 'number',
                'stacked?' => 'true',
                'filters?' => 'Filter[]',
                // Said when there is nothing to draw.
                'empty?' => 'string',
                // Where each label leads, or null where it leads nowhere.
                'links?' => '(string | null)[]',
            ],
        ],
        'Series' => [
            'One line, or the bars of one colour. "shown" has each value as it is written, unit and all. A "color" is only there when it means something; any other is the interface\'s to choose. One that is a "line" is drawn as one over the bars of the others, to compare them with.',
            [
                'name' => 'string',
                'values' => '(number | null)[]',
                'shown' => '(string | null)[]',
                'color?' => 'Color',
                'line?' => 'true',
            ],
        ],
        'Act' => [
            'Something to do. One with a "link" is a link. One with a "form" is asked for with GET /api/act when it is pressed, which has the dialog to show, be it one without fields. One with "confirm" alone has its dialog here. "quiet" shows the mark alone, with the label for those who hear it. On a screen "off" is one that cannot be used now; in a list the row says so.',
            [
                'name' => 'string',
                'label' => 'string',
                'mark?' => 'Mark',
                'color?' => '"red" | "gray" | "amber"',
                'quiet?' => 'true',
                'link?' => 'string',
                'newTab?' => 'true',
                'confirm?' => 'Confirm',
                'form?' => 'true',
                'queued?' => 'true',
                'off?' => 'true',
                // On a row's page its form stands open at the foot, ready to be written in.
                'open?' => 'true',
            ],
        ],
        'Confirm' => [
            'What is asked before an action is done, and the button that does it.',
            ['title' => 'string', 'text?' => 'string', 'button' => 'string'],
        ],
        'ActForm' => [
            'GET /api/act?resource=&action=&at=, or page= in place of resource=, with key, or with owner and part, as they apply: the dialog of an action. For several rows it has no key.',
            [
                'title' => 'string',
                'text?' => 'string',
                'button' => 'string',
                'color?' => '"red" | "gray" | "amber"',
                'blocks' => 'Block[]',
                'form' => 'FormStart',
            ],
        ],
        'ActNow' => [
            'POST /api/act: does it, to the rows of these keys: one with at=row and at=page, one or more with at=bulk, none with at=header and on a page that is about no row. It answers Done, or 422 with the form\'s errors. "once" is a text of the browser\'s own making, at least 16 characters of A-Z, a-z, 0-9, "-" and "_", new for each time something is meant to be done, and the same when it is only sent again: what was done already is then not done twice, and answered as it was. After an error that has a status it may be used again.',
            [
                'resource?' => 'string',
                'page?' => 'string',
                'action' => 'string',
                'at' => 'At',
                'owner?' => 'string',
                'part?' => 'string',
                'on?' => 'Record<string, string>',
                'keys' => 'string[]',
                'values?' => 'Record<string, FieldValue>',
                'once' => 'string',
            ],
        ],
        'Save' => [
            'POST /api/r/{resource} makes a row and PATCH /api/r/{resource}/{key} changes one; both answer Done. The values are the whole form\'s, and "changed" names those that are not what the form opened with, by whoever: only they are written. A new row is written whole. DELETE /api/r/{resource}/{key} has no body and answers Done. "opened" is what each field in "changed" held when the form was opened, as it was sent. Of a repeater only rows that were in it then are deleted by being left out, and only what is not as it was then is written. When a field that is to be written holds something else by now, someone else changed it: nothing is saved, and the answer is 409 with "now" in the error. Sent again with that as "opened", it is written over what they wrote.',
            [
                'values' => 'Record<string, FieldValue>',
                'changed' => 'string[]',
                'opened?' => 'Record<string, FieldValue>',
                'once' => 'string',
            ],
        ],
        'Done' => [
            'It is done, as far as it could be. Without "to" what is seen is asked for again. "failed" are the rows it could not be done to, and "run" is one that goes on, for GET /api/runs/{id}.',
            ['message?' => 'string', 'to?' => 'string', 'failed?' => 'FailedRow[]', 'run?' => 'string'],
        ],
        'FailedRow' => [
            'A row something could not be done to, what it is called, and why.',
            ['key' => 'string', 'title' => 'string', 'message' => 'string'],
        ],
        'Run' => [
            'GET /api/runs/{id}: how far an action is that goes on after its answer, asked by whoever began it. "done" counts those that failed too, of which the first 100 are told.',
            [
                'title' => 'string',
                'total' => 'number',
                'done' => 'number',
                'failures' => 'number',
                'failed' => 'FailedRow[]',
                'ended' => 'boolean',
            ],
        ],
        'FormStart' => [
            'What a form holds when it is opened, and which it is. "button" is what saves it or does it. "files" are those its upload fields hold already, by their ids.',
            [
                ...self::PLACE,
                'button' => 'string',
                'values' => 'Record<string, FieldValue>',
                'state' => 'FormState',
                'files?' => 'Record<string, File>',
            ],
        ],
        'Ratio' => ['The shape of a picture: 16 by 9.', ['width' => 'number', 'height' => 'number']],
        'File' => [
            'A file of a form. POST /api/files answers one: a multipart form with the fields that say which form it is (resource, key, action, at, owner, part), "field" and "file". It waits an hour to be saved, for whoever sent it. "image" is an address to show it by, as src takes it.',
            ['id' => 'string', 'name' => 'string', 'size?' => 'number', 'image?' => 'string'],
        ],
        'Item' => [
            'A row of a repeater. One that is there already has a key, and one left out that the form was opened with is deleted.',
            ['key?' => 'string', 'values' => 'Record<string, FieldValue>'],
        ],
        'Options' => [
            'GET /api/options, with the fields that say which form it is, "field" and "q": what a select with "search" offers for it, some 50 at most. In a repeater the field is "releases.system". For a filter with "search" there is "filter" in place of "field", and no action: the resource, or the page or the owner with the part, say whose filter it is.',
            ['options' => 'Option[]'],
        ],
        'Preview' => [
            'POST /api/preview { text }: Markdown as HTML. PHP made every tag of it, and what was written is text in them, so it is safe to put in the page.',
            ['html' => 'string'],
        ],
        'Shown' => [
            'What of a form is hidden, by the blocks\' ids, and required, by the fields\' names.',
            ['hidden' => 'string[]', 'required' => 'string[]'],
        ],
        'Switch' => [
            'What a yes-or-no field makes of the form at once, before the server has answered.',
            ['on' => 'Shown', 'off' => 'Shown'],
        ],
        'FormState' => [
            'What the server says of a form as it is filled in now.',
            [
                'hidden' => 'string[]',
                'required' => 'string[]',
                'options' => 'Record<string, Option[]>',
                'switches' => 'Record<string, Switch>',
            ],
        ],
        'Change' => [
            'POST /api/live: the live fields that changed since the last answer, with the whole form and which it is.',
            [
                ...self::PLACE,
                'turn' => 'number',
                'values' => 'Record<string, FieldValue>',
                'changed' => 'string[]',
                'byHand' => 'string[]',
            ],
        ],
        'Changed' => [
            'Its answer: what the server set, and the form\'s state after it.',
            ['turn' => 'number', 'set' => 'Record<string, FieldValue>', 'state' => 'FormState'],
        ],
        'Failure' => ['Any answer that is an error.', ['error' => 'Problem']],
        'Problem' => [
            'What went wrong, in words for whoever uses the panel. "fields" are whole sentences by the field\'s name, or by "releases.0.sha1" in a repeater. "now" is what fields hold that someone else changed while the form was open.',
            [
                'status' => 'number',
                'message' => 'string',
                'fields?' => 'Record<string, string[]>',
                'now?' => 'Now',
            ],
        ],
        'Now' => [
            'What someone else wrote meanwhile in fields that a form changes too, with the files and the options that these show. A repeater is as the form was opened with it, but for the fields that were changed.',
            [
                'values' => 'Record<string, FieldValue>',
                'files?' => 'Record<string, File>',
                'options?' => 'Record<string, Option[]>',
            ],
        ],
    ];

    /**
     * Names for a choice of literals or of other types.
     *
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'Color' => ['The colours a value can have.', self::literals(array_column(Color::cases(), 'value'))],
            'Mark' => [
                'An icon of Hugeicons\' free set, by its name: "user-group". Its drawing is in Panel.icons, or in "icons" beside what names it.',
                'string',
            ],
            'At' => [
                'Where an action stands: on each row of a list, on several chosen, at the list\'s head, or on a row\'s page.',
                '"row" | "bulk" | "header" | "page"',
            ],
            'FieldValue' => [
                'What a field of a form holds: a list of values for a select of many, of ids for an upload, of rows for a repeater.',
                'string | boolean | string[] | Item[]',
            ],
        ];
    }

    /**
     * Every shape that is not a block, by its name.
     *
     * @return array<string, array{string, array<string, string>}>
     */
    public static function shapes(): array
    {
        return [...self::VALUES, ...self::SCREENS];
    }

    /**
     * Every block's fields, by what it "is".
     *
     * @return array<string, array<string, string>>
     */
    public static function blocks(): array
    {
        return self::BLOCKS;
    }

    /**
     * The interface's types: ui/src/protocol.ts.
     */
    public static function typescript(): string
    {
        $text = "// Written by `composer protocol` from src/Protocol/Protocol.php. Change it there.\n";
        foreach (self::names() as $name => [$about, $type]) {
            $text .= "\n/** {$about} */\nexport type {$name} = {$type};\n";
        }
        foreach (self::shapes() as $name => [$about, $fields]) {
            $text .= "\n/** {$about} */\nexport interface {$name} {\n" . self::fields($fields) . "}\n";
        }
        $blocks = [];
        foreach (self::BLOCKS as $is => $fields) {
            $blocks[$is] = str_replace(' ', '', ucwords(str_replace('-', ' ', $is))) . 'Block';
            $text .= "\nexport interface {$blocks[$is]} {\n" . self::fields(['is' => "\"{$is}\"", ...$fields]) . "}\n";
        }
        return (
            $text
            . "\n/** Anything a screen is made of. */\nexport type Block =\n  | "
            . implode("\n  | ", $blocks)
            . ";\n"
        );
    }

    /**
     * @param array<string, string> $fields
     */
    private static function fields(array $fields): string
    {
        $text = '';
        foreach ($fields as $name => $type) {
            $text .= "  {$name}: {$type};\n";
        }
        return $text;
    }

    /**
     * @param list<string> $values
     */
    private static function literals(array $values): string
    {
        return implode(' | ', array_map(static fn(string $value): string => "\"{$value}\"", $values));
    }
}
