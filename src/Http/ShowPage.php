<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Http\HttpException;

/**
 * A page that is about no one row.
 */
final readonly class ShowPage
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $page, Request $request): array
    {
        $person = Gate::person($request);
        $described = $this->panel->page($page);
        // One that may not be seen is answered as one that is not there.
        if ($described === null || !$this->access->may($person, 'see', $described->page, null)) {
            throw new HttpException(404, 'There is no such page.');
        }
        return [
            'title' => $described->label,
            'blocks' => $described->draw(Given::to($person, $this->access)),
            'actions' => [],
        ];
    }
}
