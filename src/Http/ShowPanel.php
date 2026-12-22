<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Panel;

/**
 * What stands around every screen: the panel's name, who this is, and the menu.
 */
final readonly class ShowPanel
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
        return [
            'name' => $this->panel->name,
            'person' => ['name' => $person->name],
            'menu' => $this->panel->menu($person, $this->access),
        ];
    }
}
