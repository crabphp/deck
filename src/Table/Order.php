<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Field;
use Crab\Tide\DescribedColumn;

/**
 * What rows are put in order by: a column of theirs, one of a model they
 * belong to, a count, or an expression of the developer's own.
 *
 * @internal
 */
final readonly class Order
{
    private function __construct(
        public ?string $path = null,
        public ?DescribedColumn $column = null,
        public ?string $count = null,
        public ?string $expression = null,
    ) {}

    public static function path(string $path, DescribedColumn $column): self
    {
        return new self(path: $path, column: $column);
    }

    public static function count(string $count): self
    {
        return new self(count: $count);
    }

    public static function expression(string $sql): self
    {
        return new self(expression: $sql);
    }

    /**
     * Whether it is a column of the rows' own table, which one query both orders by and reads.
     */
    public function isOwn(): bool
    {
        return $this->path !== null && !str_contains($this->path, '.');
    }

    /**
     * Whether a cursor's value could be one of these. A cursor comes from the
     * browser, and a database may fail on a date that is none.
     */
    public function holds(mixed $value): bool
    {
        if ($value === null) {
            // A row that belongs to nothing has no value, whatever the column is.
            return !$this->isOwn() || $this->column?->nullable === true;
        }
        $type = $this->count !== null ? Field::INT : $this->column->type ?? Field::MIXED;
        return match ($type) {
            Field::INT => is_int($value) || is_string($value) && preg_match('/^-?\d{1,20}$/D', $value) === 1,
            Field::FLOAT => is_int($value) || is_float($value) || is_string($value) && is_numeric($value),
            Field::BOOL => in_array($value, [0, 1, '0', '1', true, false], true),
            Field::DATE => is_string($value) && self::isDate($value),
            default => is_scalar($value) && !is_bool($value),
        };
    }

    private static function isDate(string $value): bool
    {
        return (
            preg_match(
                '/^(\d{4})-(\d\d)-(\d\d)([ T]([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d)?)?$/D',
                $value,
                $match,
            ) === 1
            && checkdate((int) $match[2], (int) $match[3], (int) $match[1])
        );
    }
}
