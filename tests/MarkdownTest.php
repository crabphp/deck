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
        self::assertSame($html, new Markdown('/admin', ['https://e.com'], false)->html($text));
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
        $html = new Markdown('/admin', ['https://e.com'], false)->html($text);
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
        foreach ([false, true] as $library) {
            $this->writes(new Markdown('/admin', ['https://e.com'], $library));
        }
    }

    private function writes(Markdown $markdown): void
    {
        $start = hrtime(true);
        foreach (['*', '_', '`', '[', '![', '> ', '- ', '**a ', '[a](', '~~', '| ', "- a\n", '\\'] as $one) {
            $markdown->html(str_repeat($one, intdiv(20_000, strlen($one))));
        }
        self::assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function addresses(): iterable
    {
        yield 'the web' => ['https://e.com/a', 'https://e.com/a'];
        yield 'a mail' => ['mailto:a@e.com', 'mailto:a@e.com'];
        yield 'a screen of the panel' => ['/r/players/7', '/admin/r/players/7'];
        yield 'one written whole' => ['/admin/r/players/7', '/admin/r/players/7'];
        yield 'another site without its scheme' => ['//e.com', null];
        yield 'the same as some browsers read it' => ['/\\e.com', null];
        yield 'a file' => ['ftp://e.com', null];
        yield 'a number to call' => ['tel:123', null];
        yield 'what runs' => ['javascript:alert(1)', null];
        yield 'beside the page' => ['e.html', null];
    }

    #[DataProvider('addresses')]
    public function testALinkLeadsToTheWebAMailOrThePanel(string $address, ?string $to): void
    {
        foreach ([false, true] as $library) {
            $html = new Markdown('/admin', ['https://e.com'], $library)->html("[words]({$address})");
            preg_match('/href="([^"]*)"/', $html, $match);
            self::assertSame($to, $match[1] ?? null, $html);
            self::assertStringContainsString('words', $html);
            self::assertSame($to !== null && !str_starts_with($to, '/'), str_contains($html, 'target="_blank"'));
        }
    }

    /**
     * What an application that has league/commonmark shows, which writes some of it in other words.
     */
    #[DataProvider('attacks')]
    public function testNothingRunsWithTheLibraryEither(string $text): void
    {
        $html = new Markdown('/admin', ['https://e.com'], true)->html($text);
        preg_match_all('/<[^>]*>/', $html, $tags);
        foreach ($tags[0] as $tag) {
            self::assertMatchesRegularExpression(
                '#^</?(p|ul|ol|li|strong|em|code|pre|del|blockquote)>$|^</a>$|^<a (rel="noopener noreferrer" target="_blank" )?href="https?://[^"<>]*"( title="[^"<>]*")?>$|^<img src="https?://[^"<>]*" alt="[^"<>]*"( title="[^"<>]*")? />$|^<code class="[^"<>]*">$#',
                $tag,
            );
        }
        self::assertTrue(mb_check_encoding($html, 'UTF-8'));
    }

    public function testTheLibraryWritesGithubsMarkdown(): void
    {
        $markdown = new Markdown('/admin', ['https://e.com'], true);
        self::assertSame(
            "<p><a rel=\"noopener noreferrer\" target=\"_blank\" href=\"https://e.com\">https://e.com</a> <del>a</del></p>\n",
            $markdown->html('https://e.com ~~a~~'),
        );
        self::assertStringContainsString('<td>1</td>', $markdown->html("| a |\n|---|\n| 1 |"));
        self::assertSame("<p>&lt;b&gt;a&lt;/b&gt;</p>\n", $markdown->html('<b>a</b>'));
        self::assertSame("<p>a</p>\n", $markdown->html('![a](data:image/png;base64,x)'));
    }

    /**
     * Whoever wrote the text would else learn who reads it, and from where.
     */
    public function testAPictureElsewhereIsALinkToIt(): void
    {
        foreach ([false, true] as $library) {
            $markdown = new Markdown('/admin', ['https://e.com'], $library);
            foreach ([
                'https://evil.example/a.png',
                'https://e.com.evil.example/a.png',
                'http://e.com/a.png',
                'https://e.com@evil.example/a.png',
            ] as $address) {
                $html = $markdown->html("![a cat]({$address})");
                self::assertStringNotContainsString('<img', $html);
                self::assertStringContainsString("href=\"{$address}\"", $html);
                self::assertStringContainsString('>a cat</a>', $html);
            }
            self::assertStringContainsString(
                '>https://evil.example/a.png</a>',
                $markdown->html('![](https://evil.example/a.png)'),
            );
            $in = $markdown->html('[![a cat](https://evil.example/a.png)](https://e.com/cats)');
            self::assertSame(1, substr_count($in, '<a '), $in);
            self::assertStringContainsString('>a cat</a>', $in);
            self::assertStringContainsString(
                '<img src="https://E.com/a.png"',
                $markdown->html('![a cat](https://E.com/a.png)'),
            );
        }
    }

    private static function link(string $to, string $words): string
    {
        return "<a href=\"{$to}\" rel=\"noopener noreferrer\" target=\"_blank\">{$words}</a>";
    }
}
