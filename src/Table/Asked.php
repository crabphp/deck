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
        $named = self::filtersOf($sent['filter'] ?? [], 'filter');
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
     * The same as it stands in an address: "q=ada&filter[plan]=pro&sort=-name".
     */
    public function query(): string
    {
        $query = http_build_query([
            ...($this->search === '' ? [] : ['q' => $this->search]),
            ...($this->filters === [] ? [] : ['filter' => $this->filters]),
            ...($this->sort === null ? [] : ['sort' => $this->sort]),
        ]);
        // Brackets and commas may stand in a query as they are, and an address is read by people too.
        return strtr($query, ['%5B' => '[', '%5D' => ']', '%2C' => ',']);
    }

    /**
     * What was asked in the body of a request: the same names, without a place to go on from.
     *
     * @param array<string, mixed> $sent
     */
    public static function body(array $sent): self
    {
        $filters = self::filtersOf($sent['filter'] ?? [], 'filter');
        foreach (['q', 'sort'] as $name) {
            self::check($name, $sent[$name] ?? '');
        }
        $search = trim((string) ($sent['q'] ?? ''));
        if (mb_strlen($search) > self::LONGEST_SEARCH) {
            throw new Refused('A search has at most ' . self::LONGEST_SEARCH . ' characters.');
        }
        return new self($search, ($sent['sort'] ?? '') === '' ? null : (string) $sent['sort'], $filters);
    }

    /**
     * Filters as they were sent, by name.
     *
     * @param string $as What they are sent as: "filter", or "on" for those of the page a part is on.
     * @return array<string, string>
     */
    public static function filtersOf(mixed $sent, string $as): array
    {
        if (!is_array($sent)) {
            throw new Refused("A filter is written {$as}[name]=value.");
        }
        $filters = [];
        foreach ($sent as $name => $value) {
            self::check($as, $value);
            $filters[(string) $name] = $value;
        }
        return $filters;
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
