<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Refused;
use Crab\Deck\Table\Asked;
use Crab\Http\HttpException;

/**
 * One table of a row's page, when it comes into view. It is named by the
 * place it has on the page, and found again in what is described for this person and this row.
 */
final readonly class ShowPart
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $person = Gate::person($request);
        $names = [];
        foreach (['resource', 'key', 'id'] as $name) {
            $value = $request->query($name);
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                throw new Refused("A part of a page is asked for by its \"{$name}\".");
            }
            $names[$name] = $value;
        }
        $described = ShowList::seen($this->panel, $this->access, $person, $names['resource']);
        $given = Given::to($person, $this->access);
        $row = ShowRow::row($described, $names['key'], $given);
        $part = $described->infolist->part($names['id'], $row, $given) ?? throw new HttpException(
            404,
            'There is no such part of this page.',
        );
        return $part->answer($given->with($row), Asked::of($request, array_keys($names)));
    }
}
