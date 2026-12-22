<?php

declare(strict_types=1);

namespace Crab\Deck\Protocol;

use Crab\Deck\Color;
use Crab\Deck\Show\Mark;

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
            ],
        ],
        'Option' => ['One choice of a select.', ['value' => 'string', 'label' => 'string']],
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
     * What loads later has only its place on the page and its title.
     */
    private const array LATER = ['id' => 'string', 'title' => 'string'];

    private const array BLOCKS = [
        'section' => [
            'id?' => 'string',
            'title?' => 'string',
            'columns?' => 'number',
            'closed?' => 'boolean',
            'in' => 'Block[]',
        ],
        'columns' => ['id?' => 'string', 'columns' => 'number', 'in' => 'Block[]'],
        'aside' => ['id?' => 'string', 'title?' => 'string', 'in' => 'Block[]'],
        'note' => ['id?' => 'string', 'text' => 'string', 'color?' => 'Color'],
        'text' => [...self::SHOWS, 'mono?' => 'boolean', 'big?' => 'boolean'],
        'image' => self::SHOWS,
        'icon' => self::SHOWS,
        'code' => self::SHOWS,
        'text-input' => [...self::INPUTS, 'placeholder?' => 'string'],
        'textarea' => [...self::INPUTS, 'placeholder?' => 'string'],
        'select' => [...self::INPUTS, 'placeholder?' => 'string', 'options?' => 'Option[]'],
        'toggle' => self::INPUTS,
        'date-time' => [...self::INPUTS, 'zone' => 'string'],
        'table' => self::LATER,
        'related' => self::LATER,
        'stats' => self::LATER,
        'chart' => self::LATER,
    ];

    private const array SCREENS = [
        'Panel' => [
            'GET /api/panel: what stands around every screen.',
            ['name' => 'string', 'person' => 'Person', 'menu' => 'MenuItem[]'],
        ],
        'Person' => [
            'Whoever uses the panel. The id is how the application knows them, and no two have one.',
            ['id' => 'string', 'name' => 'string'],
        ],
        'MenuItem' => [
            'A screen in the menu, and its address under the panel\'s. Items of one group follow one another.',
            ['label' => 'string', 'to' => 'string', 'group?' => 'string', 'badge?' => 'string', 'mark?' => 'Mark'],
        ],
        'SignIn' => [
            'POST /api/session. It answers Panel; 422 when the two do not go together, and 429 after too many tries, both with words to show. DELETE /api/session answers 204. Every other address answers 401 to nobody.',
            ['name' => 'string', 'password' => 'string'],
        ],
        'List' => [
            'GET /api/r/{resource}, and /api/part?resource=&key=&id= for one inside a row\'s page. Both take q, sort, filter[name] and after.',
            [
                'title' => 'string',
                // What can be searched, in words for the empty field; without it nothing can.
                'search?' => 'string',
                'columns' => 'Column[]',
                'filters' => 'Filter[]',
                // What the rows are in order of now, "-name" for the largest first; null when that is no column of the list.
                'sort' => 'string | null',
                'rows' => 'Row[]',
                // What after= takes for the rows that follow; null at the end.
                'next' => 'string | null',
                'total?' => 'number',
                'empty?' => 'string',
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
            'A row of a list: a cell for each column, and the screen it opens, or a whole address, https://..., elsewhere.',
            ['key' => 'string', 'to?' => 'string', 'cells' => '(Value | null)[]'],
        ],
        'Filter' => [
            'What a list can be narrowed by. Its value is what applies now, its default included: an option\'s, "1" for a toggle, "yes" or "no". Left out of the address the default applies, and sent empty, filter[name]=, nothing does.',
            [
                'is' => '"select" | "toggle" | "yes-no"',
                'name' => 'string',
                'label' => 'string',
                'options?' => 'Option[]',
                'value' => 'string | null',
            ],
        ],
        'Screen' => [
            'GET /api/p/{page}, /api/r/{resource}/{key} and /api/r/{resource}/new: one screen.',
            ['title' => 'string', 'blocks' => 'Block[]', 'form?' => 'FormStart'],
        ],
        'FormStart' => [
            'What a form holds when it is opened.',
            ['resource' => 'string', 'values' => 'Record<string, FieldValue>', 'state' => 'FormState'],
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
            'POST /api/live: the live fields that changed since the last answer, with the whole form.',
            [
                'resource' => 'string',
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
            'What went wrong, in words for whoever uses the panel.',
            ['status' => 'number', 'message' => 'string'],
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
            'Mark' => ['The marks an icon can be.', self::literals(array_column(Mark::cases(), 'value'))],
            'FieldValue' => ['What a field of a form holds.', 'string | boolean'],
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
