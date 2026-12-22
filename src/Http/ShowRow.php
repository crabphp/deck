<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\DescribedResource;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Http\HttpException;
use Crab\Tide\Model;

/**
 * One row of a resource, laid out by its infolist.
 */
final readonly class ShowRow
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, string $key, Request $request): array
    {
        $person = Gate::person($request);
        $described = ShowList::seen($this->panel, $this->access, $person, $resource);
        $given = Given::to($person, $this->access);
        $row = self::row($described, $key, $given);
        return [
            'title' => $described->titleOf($row, $given),
            'blocks' => $described->infolist->draw($row, $given),
            'actions' => $described->infolist->acts($row, $given),
        ];
    }

    /**
     * @internal
     */
    public static function row(DescribedResource $described, string $key, Given $given): Model
    {
        return (
            $described->find($key, $given) ?? throw new HttpException(
                404,
                'There is no ' . mb_strtolower($described->one) . ' with this key.',
            )
        );
    }
}
