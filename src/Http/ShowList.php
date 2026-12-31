<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\DescribedResource;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Deck\Show\Icons;
use Crab\Deck\Table\Asked;
use Crab\Http\HttpException;

/**
 * The rows of a resource, as they were asked for: searched, in an order, filtered.
 */
final readonly class ShowList
{
    public function __construct(
        private Panel $panel,
        private Access $access,
        private Icons $icons,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, Request $request): array
    {
        $person = Gate::person($request);
        $described = self::seen($this->panel, $this->access, $person, $resource);
        $given = Given::to($person, $this->access);
        return $this->icons->with([
            ...$described->table->read($given, Asked::of($request), $described->label),
            ...$described->table->drawViews($given),
            ...($described->table->exports($given) ? ['export' => true] : []),
        ], $described->icons);
    }

    /**
     * The resource, when this person may see it. One they may not is answered as one that is not there.
     *
     * @internal
     */
    public static function seen(Panel $panel, Access $access, Person $person, string $resource): DescribedResource
    {
        $described = $panel->resource($resource);
        if ($described === null || !$access->may($person, 'see', $described->resource, null)) {
            throw new HttpException(404, 'There is no such page.');
        }
        return $described;
    }
}
