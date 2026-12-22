<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Http\Request;
use Crab\Deck\Refused;

/**
 * What a browser asked of a list: words to search, an order, filters and
 * the place to go on from. Only its form is checked here. Whether the list
 * has such a sort or filter is asked of its description, for this person.
 *
 * @internal
 */
final readonly class Asked
{
    private const int LONGEST_SEARCH = 200;

    /**
     * @param string $search Empty when nothing is searched.
     * @param string|null $sort A column's name, with "-" before it for the largest first; null for the list's own order.
     * @param array<string, string> $filters By name. An empty one takes a filter's default off.
     */
    public function __construct(
        public string $search = '',
        public ?string $sort = null,
        public array $filters = [],
        public ?string $after = null,
    ) {}

    /**
     * @param list<string> $also What else the address has, which is not the list's to read.
     */
    public static function of(Request $request, array $also = []): self
    {
        $sent = $request->getQueryParams();
        $filters = $sent['filter'] ?? [];
        unset($sent['filter']);
        foreach ($also as $name) {
            unset($sent[$name]);
        }
        foreach ($sent as $name => $value) {
            if (!in_array($name, ['q', 'sort', 'after'], true)) {
                throw new Refused('A list takes no ' . Refused::quoted($name) . '.');
            }
            self::check($name, $value);
        }
        if (!is_array($filters)) {
            throw new Refused('A filter is written filter[name]=value.');
        }
        $named = [];
        foreach ($filters as $name => $value) {
            self::check('filter', $value);
            $named[(string) $name] = $value;
        }
        $search = trim((string) ($sent['q'] ?? ''));
        if (mb_strlen($search) > self::LONGEST_SEARCH) {
            throw new Refused('A search has at most ' . self::LONGEST_SEARCH . ' characters.');
        }
        return new self(
            $search,
            ($sent['sort'] ?? '') === '' ? null : $sent['sort'],
            $named,
            ($sent['after'] ?? '') === '' ? null : $sent['after'],
        );
    }

    /**
     * @phpstan-assert string $value
     */
    private static function check(string $name, mixed $value): void
    {
        // Text that is none would be an error of the database, not of whoever sent it.
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new Refused("\"{$name}\" takes one text.");
        }
    }
}
