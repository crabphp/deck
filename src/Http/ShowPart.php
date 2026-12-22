<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Refused;
use Crab\Deck\Show\Icons;
use Crab\Deck\Table\Asked;
use Crab\Http\HttpException;

/**
 * One part of a page, when it comes into view: a list, numbers or a chart.
 * It is named by the place it has on the page, and found again in what is
 * described for this person and this row.
 */
final readonly class ShowPart
{
    private const array NAMES = ['resource', 'key', 'page', 'id'];

    public function __construct(
        private Finder $finder,
        private Icons $icons,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $person = Gate::person($request);
        $sent = $request->getQueryParams();
        $of = [];
        foreach (self::NAMES as $name) {
            $value = $sent[$name] ?? null;
            if ($value !== null && (!is_string($value) || !mb_check_encoding($value, 'UTF-8'))) {
                throw new Refused("\"{$name}\" takes one text.");
            }
            $of[$name] = $value;
        }
        $ofPage = $of['page'] !== null && $of['resource'] === null && $of['key'] === null;
        $ofRow = $of['page'] === null && $of['resource'] !== null && $of['key'] !== null;
        if ($of['id'] === null || $ofPage === $ofRow) {
            throw new Refused(
                'A part is asked for by its "id", with its "page", or with the "resource" and "key" of its row.',
            );
        }
        $on = Asked::filtersOf($sent['on'] ?? [], 'on');
        $given = $this->finder->given($person);
        if ($ofPage) {
            $page = $described = $this->finder->page((string) $of['page'], $person);
            $given = $page->given($on, $given);
            $part = $page->part($of['id'], $given);
        } else {
            if ($on !== []) {
                throw new Refused('The page of a row has no filters.');
            }
            $described = $this->finder->resource((string) $of['resource'], $person);
            $row = $this->finder->row($described, (string) $of['key'], $given);
            $part = $described->infolist->part($of['id'], $row, $given);
            $given = $given->with($row);
        }
        if ($part === null) {
            throw new HttpException(404, 'There is no such part of this page.');
        }
        return $this->icons->with(
            $part->answer($given, Asked::of($request, [...self::NAMES, 'on'])),
            $described->icons,
        );
    }
}
