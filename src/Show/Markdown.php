<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * Markdown as HTML, for Text::markdown() and for a look at what is being
 * written: headings, paragraphs, lists, quotes, code, tables, rules, links,
 * pictures and emphasis, as GitHub writes them. HTML in the text is text, and
 * a link leads to the web, to a mail or to a screen of the panel, so what
 * comes out is safe in a page. A picture is shown when it is on a site that
 * `deck.images` names, and is a link to it otherwise: whoever wrote the text
 * would else be told who reads it, and from where.
 *
 * It is no whole CommonMark. An application that has league/commonmark is
 * given what that makes of the text, in both places.
 *
 * @internal
 */
final readonly class Markdown
{
    /**
     * Quotes and lists within one another. Deeper ones are text.
     */
    private const int DEEPEST = 8;

    private const string BREAK = '/^ {0,3}([-*_])(?:\s*\1){2,}\s*$/';
    private const string FENCE = '/^ {0,3}(`{3,}|~{3,})\s*([\w+#.-]*)[^`]*$/';
    private const string HEADING = '/^ {0,3}(#{1,6})(?:\s+(.*?))?(?:\s+#+)?\s*$/';
    private const string ITEM = '/^( {0,3})([-*+]|\d{1,9}[.)])(?:(\s+)(.*)|\s*)$/s';
    private const string DIVIDER = '/^ {0,3}\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/';

    private ?CommonMark $library;

    /**
     * @param string $path The panel's own, "/admin", which its addresses are under.
     * @param list<string> $images The sites whose pictures are shown: "https://cdn.example.com".
     * @param bool|null $library Whether league/commonmark writes it; null when it does where it is installed.
     */
    public function __construct(
        private string $path = '',
        private array $images = [],
        ?bool $library = null,
    ) {
        $this->library = $library ?? CommonMark::isInstalled()
            ? new CommonMark($this->link(...), $this->picture(...))
            : null;
    }

    /**
     * What a link leads to: the web, a mail, or "/r/players/7", a screen of the panel. Null for anything else.
     */
    public function link(string $address): ?string
    {
        $address = trim($address);
        if (preg_match('~^(https?://|mailto:)[^\x00-\x20]+$~iD', $address) === 1) {
            return $address;
        }
        // "//elsewhere.com" and "/\elsewhere.com" are other sites, not addresses of this one.
        if (preg_match('~^/(?![/\\\\]|%5c)[^\x00-\x20\\\\]*$~iD', $address) !== 1) {
            return null;
        }
        return str_starts_with($address, $this->path . '/') ? $address : $this->path . $address;
    }

    public static function leavesPanel(string $address): bool
    {
        return !str_starts_with($address, '/');
    }

    /**
     * Where a picture is that is shown; null for one that is not.
     */
    public function picture(string $address): ?string
    {
        $address = trim($address);
        $site = preg_match('~^(https?://[^/?#\x00-\x20\\\\]+)(?:[/?#][^\x00-\x20]*)?$~iD', $address, $match) === 1
            ? $match[1]
            : null;
        return $site !== null && in_array(strtolower($site), $this->images, true) ? $address : null;
    }

    public function html(string $text): string
    {
        if ($this->library !== null) {
            return $this->library->html(mb_scrub($text));
        }
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], mb_scrub($text));
        return $this->blocks(explode("\n", $text), 0);
    }

    /**
     * @param list<string> $lines
     */
    private function blocks(array $lines, int $depth, bool $tight = false): string
    {
        $html = '';
        $count = count($lines);
        for ($at = 0; $at < $count;) {
            $line = $lines[$at];
            if (trim($line) === '') {
                $at++;
                continue;
            }
            if (preg_match(self::FENCE, $line, $match) === 1) {
                [$code, $at] = $this->fenced($lines, $at + 1, $match[1]);
                $html .= '<pre><code>' . self::plain($code) . "</code></pre>\n";
                continue;
            }
            if (preg_match(self::HEADING, $line, $match) === 1) {
                $level = strlen($match[1]);
                $html .= "<h{$level}>" . $this->inline(trim($match[2] ?? '')) . "</h{$level}>\n";
                $at++;
                continue;
            }
            if (preg_match(self::BREAK, $line) === 1) {
                $html .= "<hr>\n";
                $at++;
                continue;
            }
            if ($depth < self::DEEPEST && preg_match('/^ {0,3}>/', $line) === 1) {
                $in = [];
                while (
                    $at < $count
                    && trim($lines[$at]) !== ''
                    && ($in === [] || !$this->starts($lines[$at]) || preg_match('/^ {0,3}>/', $lines[$at]) === 1)
                ) {
                    $in[] = (string) preg_replace('/^ {0,3}> ?/', '', $lines[$at++]);
                }
                $html .= "<blockquote>\n" . $this->blocks($in, $depth + 1) . "</blockquote>\n";
                continue;
            }
            if ($depth < self::DEEPEST && preg_match(self::ITEM, $line) === 1) {
                [$list, $at] = $this->items($lines, $at, $depth);
                $html .= $list;
                continue;
            }
            if (str_contains($line, '|') && preg_match(self::DIVIDER, $lines[$at + 1] ?? '') === 1) {
                [$table, $next] = $this->table($lines, $at);
                if ($table !== null) {
                    $html .= $table;
                    $at = $next;
                    continue;
                }
            }
            if (preg_match('/^ {4}/', $line) === 1) {
                $code = [];
                while ($at < $count && (trim($lines[$at]) === '' || str_starts_with($lines[$at], '    '))) {
                    $code[] = substr($lines[$at++], 4);
                }
                $html .= '<pre><code>' . self::plain(rtrim(implode("\n", $code)) . "\n") . "</code></pre>\n";
                continue;
            }
            $paragraph = [];
            do {
                $paragraph[] = ltrim($lines[$at++]);
            } while ($at < $count && trim($lines[$at]) !== '' && !$this->starts($lines[$at]));
            $words = $this->inline(rtrim(implode("\n", $paragraph)));
            $html .= $tight ? "{$words}\n" : "<p>{$words}</p>\n";
        }
        return $html;
    }

    /**
     * Whether a line ends the paragraph before it.
     */
    private function starts(string $line): bool
    {
        if (preg_match(self::ITEM, $line, $match) === 1) {
            // A number in a sentence that happens to begin a line is no list, but a list may begin with one.
            return ($match[4] ?? '') !== '' && (ctype_digit($match[2][0]) ? (int) $match[2] === 1 : true);
        }
        return (
            preg_match(self::FENCE, $line) === 1
            || preg_match(self::HEADING, $line) === 1
            || preg_match(self::BREAK, $line) === 1
            || preg_match('/^ {0,3}>/', $line) === 1
        );
    }

    /**
     * @param list<string> $lines
     * @return array{string, int}
     */
    private function fenced(array $lines, int $at, string $fence): array
    {
        $code = '';
        $end = '/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}\s*$/';
        for (; $at < count($lines); $at++) {
            if (preg_match($end, $lines[$at]) === 1) {
                return [$code, $at + 1];
            }
            $code .= $lines[$at] . "\n";
        }
        return [$code, $at];
    }

    /**
     * @param list<string> $lines
     * @return array{string, int}
     */
    private function items(array $lines, int $at, int $depth): array
    {
        preg_match(self::ITEM, $lines[$at], $first);
        $numbered = ctype_digit($first[2][0]);
        $mark = substr($first[2], -1);
        $items = [];
        $loose = $blank = false;
        for ($count = count($lines); $at < $count; $at++) {
            $line = $lines[$at];
            $last = array_key_last($items);
            if (trim($line) === '') {
                $blank = true;
                if ($last !== null) {
                    $items[$last]['lines'][] = '';
                }
                continue;
            }
            if ($last !== null && strspn($line, ' ') >= $items[$last]['indent']) {
                $loose = $loose || $blank;
                $items[$last]['lines'][] = substr($line, $items[$last]['indent']);
            } elseif (
                preg_match(self::BREAK, $line) !== 1
                && preg_match(self::ITEM, $line, $match) === 1
                && ctype_digit($match[2][0]) === $numbered
                && substr($match[2], -1) === $mark
            ) {
                $loose = $loose || $blank && $last !== null;
                $space = min(strlen($match[3] ?? ' ') ?: 1, 4);
                $items[] = [
                    'indent' => strlen($match[1] . $match[2]) + $space,
                    'lines' => [$match[4] ?? ''],
                ];
            } elseif (!$blank && $last !== null && !$this->starts($line)) {
                // A paragraph goes on without being moved in.
                $items[$last]['lines'][] = ltrim($line);
            } else {
                break;
            }
            $blank = false;
        }
        $tag = $numbered ? 'ol' : 'ul';
        $from = $numbered && (int) $first[2] !== 1 ? ' start="' . (int) $first[2] . '"' : '';
        $html = "<{$tag}{$from}>\n";
        foreach ($items as $item) {
            $html .= '<li>' . trim($this->blocks($item['lines'], $depth + 1, !$loose)) . "</li>\n";
        }
        return ["{$html}</{$tag}>\n", $at];
    }

    /**
     * @param list<string> $lines
     * @return array{string|null, int} Null when what looked like the head of a table is none.
     */
    private function table(array $lines, int $at): array
    {
        $head = self::cells($lines[$at]);
        $width = count($head);
        if (count(self::cells($lines[$at + 1])) !== $width) {
            return [null, $at];
        }
        $row = fn(array $cells, string $tag): string => (
            '<tr>'
            . implode('', array_map(
                fn(string $cell): string => "<{$tag}>{$this->inline($cell)}</{$tag}>",
                array_slice(array_pad($cells, $width, ''), 0, $width),
            ))
            . "</tr>\n"
        );
        $html = "<table>\n<thead>\n" . $row($head, 'th') . "</thead>\n<tbody>\n";
        for ($at += 2; $at < count($lines) && trim($lines[$at]) !== '' && !$this->starts($lines[$at]); $at++) {
            $html .= $row(self::cells($lines[$at]), 'td');
        }
        return ["{$html}</tbody>\n</table>\n", $at];
    }

    /**
     * @return list<string>
     */
    private static function cells(string $line): array
    {
        $line = (string) preg_replace('/^\s*\||(?<!\\\\)\|\s*$/', '', $line);
        $cells = preg_split('/(?<!\\\\)\|/', $line) ?: [];
        return array_map(static fn(string $cell): string => str_replace('\|', '|', trim($cell)), $cells);
    }

    /**
     * What is in a line. What is made is put aside and stands in the text as a number between two characters that no
     * text has, so that nothing is read twice.
     */
    private function inline(string $text): string
    {
        $made = [];
        $keep = static function (string $html) use (&$made): string {
            $made[] = $html;
            return "\x02" . (count($made) - 1) . "\x03";
        };
        $text = str_replace(["\x02", "\x03"], '', $text);
        // Code first, in which nothing else is read; then what is told not to be read.
        $text = (string) preg_replace_callback(
            '/(?<!`)(`+)(?!`)(.{1,5000}?)(?<!`)\1(?!`)/s',
            static fn(array $m): string => $keep('<code>' . self::plain(self::unpadded($m[2])) . '</code>'),
            $text,
        );
        $text = (string) preg_replace_callback(
            '/\\\\([!-\/:-@\[-`{-~])/',
            static fn(array $m): string => $keep(self::plain($m[1])),
            $text,
        );
        $address = '\(\s*<?([^\s<>()]*(?:\([^\s<>()]*\)[^\s<>()]*)*)>?(?:\s+(?:"[^"]*"|\'[^\']*\'))?\s*\)';
        $text = (string) preg_replace_callback(
            "/!\[([^\]]*)\]{$address}/",
            function (array $m) use ($keep): string {
                $source = $this->picture($m[2]);
                return $source === null
                    ? '[' . ($m[1] === '' ? $m[2] : $m[1]) . "]({$m[2]})"
                    : $keep('<img src="' . self::plain($source) . '" alt="' . self::plain($m[1]) . '">');
            },
            $text,
        );
        $link = static fn(string $to, string $in): array => [
            $keep(
                '<a href="'
                . self::plain($to)
                . '"'
                . (self::leavesPanel($to) ? ' rel="noopener noreferrer" target="_blank"' : '')
                . '>',
            ),
            $in,
            $keep('</a>'),
        ];
        $text = (string) preg_replace_callback(
            "/\[((?:[^\[\]]|\[[^\[\]]*\])*)\]{$address}/",
            function (array $m) use ($link): string {
                $to = $this->link($m[2]);
                // A picture that is not shown is a link, and there is none in another.
                $in = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $m[1]);
                return $to === null ? $in : implode('', $link($to, $in));
            },
            $text,
        );
        $text = (string) preg_replace_callback(
            '#<(https?://[^\s<>]+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+)>|(?<![\w/"\x03])(https?://[^\s<>\x02]*[^\s<>\x02.,:;!?\'")\]*_~])#i',
            static function (array $m) use ($link): string {
                $to = $m[2] ?? $m[1];
                return implode('', $link(str_contains($to, '://') ? $to : "mailto:{$to}", $to));
            },
            $text,
        );
        $text = self::plain($text);
        foreach ([
            '/\*\*\*(?=\S)(.{1,1000}?)(?<=\S)\*\*\*/s' => '<strong><em>$1</em></strong>',
            '/\*\*(?=\S)(.{1,1000}?)(?<=\S)\*\*(?!\*)/s' => '<strong>$1</strong>',
            '/(?<!\w)__(?=\S)(.{1,1000}?)(?<=\S)__(?!\w)/s' => '<strong>$1</strong>',
            '/(?<!\*)\*(?=[^\s*])(.{1,1000}?)(?<=[^\s*])\*(?!\*)/s' => '<em>$1</em>',
            '/(?<![\w_])_(?=[^\s_])(.{1,1000}?)(?<=[^\s_])_(?![\w_])/s' => '<em>$1</em>',
            '/~~(?=\S)(.{1,1000}?)(?<=\S)~~/s' => '<del>$1</del>',
            '/ {2,}\n|\\\\\n/' => "<br>\n",
        ] as $mark => $html) {
            $text = (string) preg_replace($mark, $html, $text);
        }
        return (string) preg_replace_callback(
            "/\x02(\\d+)\x03/",
            static function (array $m) use (&$made): string {
                return $made[(int) $m[1]] ?? '';
            },
            $text,
        );
    }

    /**
     * Code between spaces, which are there so that it may begin with a "`".
     */
    private static function unpadded(string $code): string
    {
        $code = str_replace("\n", ' ', $code);
        return trim($code) !== '' && $code[0] === ' ' && $code[-1] === ' ' ? substr($code, 1, -1) : $code;
    }

    private static function plain(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5);
    }
}
