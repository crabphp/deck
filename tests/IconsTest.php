<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Deck\Show\Icons;
use PHPUnit\Framework\TestCase;

final class IconsTest extends TestCase
{
    public function testEveryIconIsFoundByItsNameAndIsPathDataAlone(): void
    {
        $file = dirname(__DIR__) . '/resources/icons/hugeicons.tsv';
        $icons = new Icons();
        $names = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $name = explode("\t", $line)[0];
            $names[] = $name;
            $drawing = $icons->drawing($name);
            self::assertNotSame([], $drawing, $name);
            foreach ($drawing as $paths) {
                self::assertMatchesRegularExpression('/^M[-MLHVCSQTAZ\d.\s,e]+$/D', $paths, $name);
            }
        }
        self::assertGreaterThan(6_000, count($names));
        $sorted = $names;
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $names, 'They are looked for by halves.');
    }

    public function testASecondNameIsTheSameIcon(): void
    {
        $icons = new Icons();
        self::assertSame($icons->drawing('home-01'), $icons->drawing('home'));
    }

    public function testANameThatIsNoneIsRefusedWithTheClosest(): void
    {
        foreach ([
            'game-controler-01' => 'game-controller-01',
            'UserGroup' => 'user-group',
            'qqqq' => 'closest',
            '' => 'closest',
            "home\n" => 'home',
            '../home' => 'home',
        ] as $name => $closest) {
            try {
                new Icons()->drawing($name);
                self::fail("\"{$name}\" was found.");
            } catch (\LogicException $error) {
                self::assertStringContainsString($closest, $error->getMessage());
            }
        }
    }
}
