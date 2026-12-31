<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Refused;
use Crab\Deck\Show\Icons;

/**
 * Looks for words in every list this person may see, as each list's own search does, and gives a few rows of each.
 */
final readonly class SearchAll
{
    private const int LONGEST_SEARCH = 200;
    private const int EACH = 5;

    public function __construct(
        private Panel $panel,
        private Access $access,
        private Icons $icons,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $words = $request->getQueryParams()['q'] ?? '';
        if (!is_string($words) || !mb_check_encoding($words, 'UTF-8')) {
            throw new Refused('"q" takes one text.');
        }
        $words = trim($words);
        if (mb_strlen($words) > self::LONGEST_SEARCH) {
            throw new Refused('A search has at most ' . self::LONGEST_SEARCH . ' characters.');
        }
        $given = Given::to(Gate::person($request), $this->access);
        $groups = [];
        foreach ($words === '' ? [] : $this->panel->searched($given, $this->access) as $one) {
            [$rows, $isMore] = $one->table->found($given, $words, self::EACH);
            if ($rows === []) {
                continue;
            }
            $groups[] = [
                'label' => $one->label,
                'to' => $one->listed->address(),
                ...($one->mark === null ? [] : ['mark' => $one->mark]),
                'rows' => $rows,
                ...($isMore ? ['more' => true] : []),
            ];
        }
        return $this->icons->with(['groups' => $groups], new \ArrayObject());
    }
}
