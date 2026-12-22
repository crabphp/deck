<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Show\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'words' => ["One\ntwo\n\nthree", "<p>One\ntwo</p>\n<p>three</p>\n"];
        yield 'headings' => ["# A *b* #\n\n### C\n####### D", "<h1>A <em>b</em></h1>\n<h3>C</h3>\n<p>####### D</p>\n"];
        yield 'emphasis' => [
            '**a** __b__ *c* _d_ ***e*** ~~f~~ snake_case_name 2 * 3 * 4 **a*b**',
            "<p><strong>a</strong> <strong>b</strong> <em>c</em> <em>d</em> <strong><em>e</em></strong> <del>f</del> snake_case_name 2 * 3 * 4 <strong>a*b</strong></p>\n",
        ];
        yield 'code' => ['`a *b* <i>` and `` ` ``', "<p><code>a *b* &lt;i&gt;</code> and <code>`</code></p>\n"];
        yield 'a block of code' => [
            "```php\n\$a = '*b*';\n\n<b>\n```\nafter",
            "<pre><code>\$a = &apos;*b*&apos;;\n\n&lt;b&gt;\n</code></pre>\n<p>after</p>\n",
        ];
        yield 'a block that never ends' => ["~~~\na", "<pre><code>a\n</code></pre>\n"];
        yield 'code by its margin' => ["    a\n    b", "<pre><code>a\nb\n</code></pre>\n"];
        yield 'a list' => [
            "- a\n- b\n  - c\n- d",
            "<ul>\n<li>a</li>\n<li>b\n<ul>\n<li>c</li>\n</ul></li>\n<li>d</li>\n</ul>\n",
        ];
        yield 'numbers' => ["3. a\n4. b", "<ol start=\"3\">\n<li>a</li>\n<li>b</li>\n</ol>\n"];
        yield 'a list after words' => ["Take:\n- a\n- b", "<p>Take:</p>\n<ul>\n<li>a</li>\n<li>b</li>\n</ul>\n"];
        yield 'a year at the start of a line' => ["It was in\n1984. Then", "<p>It was in\n1984. Then</p>\n"];
        yield 'a list with room' => ["- a\n\n- b", "<ul>\n<li><p>a</p></li>\n<li><p>b</p></li>\n</ul>\n"];
        yield 'a quote' => ["> a\n> b\n\nc", "<blockquote>\n<p>a\nb</p>\n</blockquote>\n<p>c</p>\n"];
        yield 'a rule' => ["a\n\n---\n***", "<p>a</p>\n<hr>\n<hr>\n"];
        yield 'a break' => ["a  \nb\\\nc", "<p>a<br>\nb<br>\nc</p>\n"];
        yield 'a table' => [
            "| a | b |\n|:--|--:|\n| 1 | x \\| y |\n| 2 |",
            "<table>\n<thead>\n<tr><th>a</th><th>b</th></tr>\n</thead>\n<tbody>\n<tr><td>1</td><td>x | y</td></tr>\n<tr><td>2</td><td></td></tr>\n</tbody>\n</table>\n",
        ];
        yield 'links' => [
            '[a *b*](https://e.com/?x=1&y=2 "t") <https://f.com> https://g.com/a_b_c. a@b.com',
            '<p>'
                . self::link('https://e.com/?x=1&amp;y=2', 'a <em>b</em>')
                . ' '
                . self::link('https://f.com', 'https://f.com')
                . ' '
                . self::link('https://g.com/a_b_c', 'https://g.com/a_b_c')
                . ". a@b.com</p>\n",
        ];
        yield 'a picture' => [
            '![a "b"](https://e.com/a.png)',
            "<p><img src=\"https://e.com/a.png\" alt=\"a &quot;b&quot;\"></p>\n",
        ];
        yield 'what is told to be left' => ['\*a\* \<b\> 1\.', "<p>*a* &lt;b&gt; 1.</p>\n"];
        yield 'nothing' => ["\n \n", ''];
    }

    #[DataProvider('texts')]
    public function testTextIsWrittenAsHtml(string $text, string $html): void
    {
        self::assertSame($html, new Markdown('/admin', false)->html($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function attacks(): iterable
    {
        yield 'a tag' => ['<script>alert(1)</script>'];
        yield 'an address that runs' => [
            '[a](javascript:alert(1)) [b](JaVaScRiPt:alert(1)) [c](data:text/html,<script>) <javascript:alert(1)>',
        ];
        yield 'one broken over lines' => ["[a](java\nscript:alert(1)) [b](&#106;avascript:alert(1))"];
        yield 'a quote in an address' => [
            '[a](https://e.com/"onmouseover="alert(1)) ![b](https://e.com/"onerror="alert(1))',
        ];
        yield 'a quote in the words of a picture' => ['![" onerror="alert(1)](https://e.com/a.png)'];
        yield 'a link in a link' => [
            '[a [b](https://e.com/"x) c](https://e.com) [![x](https://e.com/a.png "x" onerror=)](https://e.com)',
        ];
        yield 'code that holds a mark of ours' => ["\x02\x30\x03 `<b>` \x02\x30\x03"];
        yield 'a picture that runs' => ['![x](javascript:alert(1)) ![y](data:image/svg+xml,<svg/onload=alert(1)>)'];
        yield 'a language that is a tag' => ["```\"><script>\na\n```"];
        yield 'no text at all' => ["\xff\xfe<b>\xc3"];
    }

    #[DataProvider('attacks')]
    public function testNothingOfTheTextIsATagOrRuns(string $text): void
    {
        $html = new Markdown('/admin', false)->html($text);
        preg_match_all('/<[^>]*>/', $html, $tags);
        foreach ($tags[0] as $tag) {
            self::assertMatchesRegularExpression(
                '#^</?(p|ul|ol|li|strong|em|code|pre|del|blockquote)>$|^</a>$|^<a href="https?://[^"<>]*" rel="noopener noreferrer" target="_blank">$|^<img src="https?://[^"<>]*" alt="[^"<>]*">$#',
                $tag,
            );
        }
        self::assertStringNotContainsString("\x02", $html);
        self::assertTrue(mb_check_encoding($html, 'UTF-8'));
    }

    public function testALongAndNastyTextIsWrittenSoon(): void
    {
        $markdown = new Markdown('/admin', false);
        $start = hrtime(true);
        foreach (['*', '_', '`', '[', '![', '> ', '- ', '**a ', '[a](', '~~', '| ', "- a\n", '\\'] as $one) {
            $markdown->html(str_repeat($one, intdiv(20_000, strlen($one))));
        }
        self::assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    private static function link(string $to, string $words): string
    {
        return "<a href=\"{$to}\" rel=\"noopener noreferrer\" target=\"_blank\">{$words}</a>";
    }
}
