<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\App;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Page;
use Crab\Deck\Resource;
use Crab\Deck\Show\Text;
use Crab\Deck\Tests\Support\About;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Deck\Tests\Support\Everyone;
use Crab\Deck\Tests\Support\PanelTestCase;
use Crab\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/Support/Panels.php';

final class PluginTest extends PanelTestCase
{
    public function testWithoutAnAccessItDoesNotStart(): void
    {
        self::assertStringContainsString('Deck does not know who may use the panel: bind Crab\Deck\Access', $this->refusal(fn(): App => $this->app(
            [About::class],
            null,
        )));
    }

    public function testWithoutAnAccessButInDebugItAnswersThisMachineAlone(): void
    {
        $app = $this->app([About::class], null, ['app' => ['debug' => true]]);
        $ask = static fn(string $url, string $from): int => $app->handle(new Request('GET', $url, serverParams: [
            'REMOTE_ADDR' => $from,
        ]))->getStatusCode();
        self::assertSame(200, $ask('http://127.0.0.1:8099/admin/api/panel', '127.0.0.1'));
        self::assertSame(200, $ask('http://localhost/admin/api/panel', '::1'));
        self::assertSame(401, $ask('http://127.0.0.1/admin/api/panel', '192.0.2.7'));
        // Another site's name can be made to point at this machine.
        self::assertSame(401, $ask('http://evil.example/admin/api/panel', '127.0.0.1'));
        self::assertSame(401, $ask('http://127.0.0.1/admin/api/panel', ''));
    }

    public function testAnApplicationsAccessIsAskedForASignInThatIsNotHereYet(): void
    {
        $app = $this->app([About::class], null, ['app' => ['debug' => true]]);
        $app->container->instance(\Crab\Deck\Access::class, new Everyone());
        $request = new Request('GET', 'http://127.0.0.1/admin/api/panel', serverParams: ['REMOTE_ADDR' => '127.0.0.1']);
        self::assertSame(401, $app->handle($request)->getStatusCode());
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'neither a resource nor a page' => [Book::class, 'is neither a resource nor a page'];
        yield 'no model' => [NoModel::class, 'has no model; write public string $model'];
        yield 'a constructor that takes something' => [Asking::class, 'takes something in its constructor'];
        yield 'a word that is not one' => [CanFly::class, 'can "fly"; $can takes "create", "edit" and "delete"'];
        yield 'a value on a page' => [ValueOnAPage::class, 'Text "name" cannot stand here'];
        yield 'a mistake in a closure' => [
            Misspelt::class,
            Misspelt::class . ', infolist, format() of Text "name" takes $valeu',
        ];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeStopsTheServerFromStarting(string $class, string $message): void
    {
        self::assertStringContainsString($message, $this->refusal(fn(): App => $this->app([$class])));
    }

    public function testTwoOfOneNameAreRefused(): void
    {
        self::assertStringContainsString('Two parts of the panel are called "about"', $this->refusal(fn(): App => $this->app([
            About::class,
            About::class,
        ])));
    }

    public function testAServiceTheContainerCannotMakeIsToldWithWhereItIsAskedFor(): void
    {
        $problems = $this->app([NeedsMore::class])->unmade();
        self::assertCount(1, $problems);
        self::assertStringContainsString(NeedsMore::class . ', infolist, format() of Text "name"', $problems[0]);
    }

    public function testASettingThatDoesNotFitIsRefused(): void
    {
        $this->expectException(\Crab\Contracts\Config\InvalidSettings::class);
        $this->app([], config: ['deck' => ['path' => 'admin']]);
    }
}

final class NoModel extends Resource {}

final class Asking extends Page
{
    public function __construct(
        public readonly Everyone $everyone,
    ) {}

    public function content(): array
    {
        return [];
    }
}

final class CanFly extends Resource
{
    public string $model = Author::class;
    public array $can = ['fly'];
}

final class ValueOnAPage extends Page
{
    public function content(): array
    {
        return [Text::make('name')];
    }
}

final class Misspelt extends Resource
{
    public string $model = Author::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(Text::make('name')->format(static fn(string $valeu): string => $valeu));
    }
}

final class Unmakeable
{
    public function __construct(
        public readonly string $dsn,
    ) {}
}

final class NeedsMore extends Resource
{
    public string $model = Author::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(Text::make('name')->format(static fn(Unmakeable $needed): string => $needed->dsn));
    }
}
