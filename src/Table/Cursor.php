<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Query;
use Crab\Deck\Refused;

/**
 * A place in an ordered list: the value the last row had in the order, and
 * its key, which tells it from the rows of the same value. What follows is
 * found by comparing with both, so rows that come and go meanwhile move
 * nothing. Nulls are first in a rising order and last in a falling one, as
 * SQLite and MySQL both sort them.
 *
 * @internal
 */
final readonly class Cursor
{
    /**
     * A longer text is not put in an address, which servers and proxies take
     * only so long. The cursor then says that it is to be looked up by the row's key.
     */
    private const int LONGEST = 500;

    /**
     * @param bool $lookedUp Whether the value is still to be asked of the database, with at().
     */
    public function __construct(
        private int|string|float|bool|null $value,
        public int|string $key,
        public bool $lookedUp = false,
    ) {}

    /**
     * The same place, with the value its row has.
     */
    public function at(int|string|float|bool|null $value): self
    {
        return new self($value, $this->key);
    }

    /**
     * @param string $list What it is a place in: a cursor of another list, or of another order, is refused there.
     */
    public function write(string $list): string
    {
        $long = is_string($this->value) && strlen($this->value) > self::LONGEST;
        $json = json_encode(
            [hash('crc32b', $list), ...($long ? [$this->key] : [$this->value, $this->key])],
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param \Closure(mixed): bool $holds Whether the order can have this value.
     * @param \Closure(mixed): bool $isKey
     * @throws Refused
     */
    public static function read(string $sent, string $list, \Closure $holds, \Closure $isKey): self
    {
        $json = base64_decode(strtr($sent, '-_', '+/'), true);
        $parts = $json === false ? null : json_decode($json, true, 2);
        if (is_array($parts) && array_is_list($parts) && ($parts[0] ?? null) === hash('crc32b', $list)) {
            if (count($parts) === 3 && $holds($parts[1]) && $isKey($parts[2])) {
                return new self($parts[1], $parts[2]);
            }
            if (count($parts) === 2 && $isKey($parts[1])) {
                return new self(null, $parts[1], true);
            }
        }
        throw self::none();
    }

    public static function none(): Refused
    {
        return new Refused('This is no place in this list. Start from its beginning.');
    }

    /**
     * Keeps the rows that follow.
     *
     * @param string|null $sorted The name of the value in the query; null when the order is the key's own.
     */
    public function follow(Query $query, ?string $sorted, string $key, bool $falling, bool $sqlite): void
    {
        $past = $falling ? '<' : '>';
        if ($sorted === null) {
            $query->where($key, $past, $this->key);
            return;
        }
        $value = $this->value;
        if ($value !== null && !$falling) {
            // What the conditions below say already, said so that an index can be used.
            $this->compare($query, 'where', $sorted, '>=', $value, $sqlite);
        }
        $query->where(function (Query $either) use ($sorted, $key, $falling, $past, $value, $sqlite): void {
            $either->where(function (Query $tied) use ($sorted, $key, $past, $value, $sqlite): void {
                $value === null
                    ? $tied->whereNull($sorted)
                    : $this->compare($tied, 'where', $sorted, '=', $value, $sqlite);
                $tied->where($key, $past, $this->key);
            });
            if ($value === null) {
                if (!$falling) {
                    $either->orWhereNotNull($sorted);
                }
                return;
            }
            $this->compare($either, 'orWhere', $sorted, $past, $value, $sqlite);
            if ($falling) {
                $either->orWhereNull($sorted);
            }
        });
    }

    /**
     * A fraction is given as text, whose every digit counts. SQLite takes a
     * text to be larger than any number when an expression is compared with
     * it, so there it is made a number again.
     */
    private function compare(
        Query $query,
        string $how,
        string $name,
        string $operator,
        int|string|float|bool $value,
        bool $sqlite,
    ): void {
        if (!is_float($value)) {
            $query->{$how}($name, $operator, $value);
            return;
        }
        $text = json_encode($value, JSON_THROW_ON_ERROR);
        $sqlite
            ? $query->{"{$how}Raw"}(self::quote($name) . " {$operator} cast(? as real)", [$text])
            : $query->{$how}($name, $operator, $text);
    }

    /**
     * A name of the description's own, table and column, as both databases quote one.
     */
    public static function quote(string $name): string
    {
        return implode('.', array_map(
            static fn(string $part): string => '`' . str_replace('`', '``', $part) . '`',
            explode('.', $name),
        ));
    }
}
