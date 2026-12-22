<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Container\Container;
use Crab\Deck\Call;
use Crab\Deck\Form\State;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Tests\Support\Author;
use Crab\Deck\Tests\Support\Book;
use Crab\Tide\Model;
use Crab\Validation\Data;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/Models.php';

final class CallTest extends TestCase
{
    public function testAClosureIsGivenValuesByNameObjectsByTypeAndServicesByType(): void
    {
        $call = $this->call(static fn(Shelf $shelf, Book $book, string $value, Person $who, int $times = 2): array => [
            $shelf->name,
            $book->title,
            $value,
            $who->name,
            $times,
        ]);
        $book = new Book();
        $book->title = 'PHP';
        self::assertSame(
            ['A', 'PHP', 'shown', 'Ada', 2],
            $call->with(new Given(['value' => 'shown'], $book, new Person('1', 'Ada'))),
        );
        self::assertSame([Shelf::class], $call->services());
    }

    public function testAClassIsMadeByTheContainerAndItsHandleCalled(): void
    {
        $call = $this->call(Stamp::class);
        $person = new Person('1', 'Ada');
        self::assertSame('A: Ada', $call->with(new Given([], $person)));
        self::assertSame([Stamp::class], $call->services());
    }

    public function testTheRowIsGivenToAParameterTypedAsAParentOfIt(): void
    {
        $call = $this->call(static fn(Model $value): string => $value::class);
        self::assertSame(Book::class, $call->with(new Given(['value' => 'x'], new Book())));
        self::assertTrue($call->takes(Book::class));
        self::assertFalse($call->takes(State::class));
    }

    public function testEachOfTwoPeopleIsAnsweredByTheSamePreparedClosure(): void
    {
        $prefix = 'person ';
        $call = $this->call(static fn(Person $person): string => $prefix . $person->id);
        $ask = static fn(string $id): mixed => $call->with(new Given([], new Person($id, $id)));
        self::assertSame(['person 1', 'person 2', 'person 1'], [$ask('1'), $ask('2'), $ask('1')]);
    }

    /**
     * @return iterable<string, array{\Closure|string, string}>
     */
    public static function impossible(): iterable
    {
        yield 'a misspelt name' => [
            static fn(string $valeu): string => $valeu,
            'Books, table, badge() takes $valeu, a string, which cannot be given. Given here: $value',
        ];
        yield 'no type' => [static fn($row) => $row, '$row, which has no type'];
        yield 'another model, which the container could make empty' => [
            static fn(Author $author): string => $author->name,
            '$author, a ' . Author::class,
        ];
        yield 'the state of a form' => [static fn(State $state): bool => $state->isNew(), '$state'];
        yield 'data nobody sent' => [static fn(Data $filters): array => $filters->toArray(), '$filters'];
        yield 'a time, which would be kept' => [
            static fn(\DateTimeImmutable $now): string => $now->format('Y'),
            '$now',
        ];
        yield 'an interface nothing is bound to' => [static fn(\Countable $all): int => count($all), '$all'];
        yield 'no such class' => [
            'App\Missing',
            'names App\Missing; give a closure, or a class with a handle() method',
        ];
        yield 'a static, which the next person would find' => [
            static function (Person $person): string {
                static $first = null;
                return $first ??= $person->id;
            },
            'keeps $first from one call to the next, as a static',
        ];
        $seen = [];
        yield 'what is taken by reference, likewise' => [
            static function (Person $person) use (&$seen): int {
                $seen[] = $person->id;
                return count($seen);
            },
            'keeps $seen from one call to the next, by reference',
        ];
        yield 'a class without handle()' => [Shelf::class, 'a class with a handle() method'];
    }

    #[DataProvider('impossible')]
    public function testWhatCannotBeGivenIsSaidBeforeAnythingIsCalled(\Closure|string $do, string $message): void
    {
        $said = '';
        try {
            $this->call($do);
        } catch (\LogicException $error) {
            $said = $error->getMessage();
        }
        self::assertStringContainsString($message, $said);
    }

    private function call(\Closure|string $do): Call
    {
        return Call::prepare($do, ['value'], [Book::class, Person::class], new Container(), 'Books, table, badge()');
    }
}

final class Shelf
{
    public string $name = 'A';
}

final class Stamp
{
    public function __construct(
        private readonly Shelf $shelf,
    ) {}

    public function handle(Person $person): string
    {
        return "{$this->shelf->name}: {$person->name}";
    }
}
