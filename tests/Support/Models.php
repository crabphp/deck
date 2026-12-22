<?php

declare(strict_types=1);

namespace Crab\Deck\Tests\Support;

use Crab\Database\Json;
use Crab\Tide\Count;
use Crab\Tide\HasMany;
use Crab\Tide\Hidden;
use Crab\Tide\Model;

enum Level: string
{
    case Beginner = 'beginner';
    case HardMode = 'hard';

    public function label(): string
    {
        return $this === self::HardMode ? 'Hard!' : 'Easy';
    }
}

enum Mood: int
{
    case GoodMood = 0;
    case BadMood = 1;
}

final class Author extends Model
{
    public int $id;
    public string $name;
    #[Hidden]
    public string $secret;
    /** @var list<Book> */
    #[HasMany(Book::class)]
    public array $books;
    #[Count('books')]
    public int $books_count;
}

final class Book extends Model
{
    public int $id;
    public ?int $author_id;
    public string $title;
    public ?string $note;
    public Level $level;
    public Mood $mood;
    public bool $in_print;
    public int $size;
    public float $price;
    public ?string $cover;
    #[Json]
    public array $meta;
    #[Hidden]
    public string $token;
    public ?\DateTimeImmutable $sold_at;
    public ?Author $author;
}
