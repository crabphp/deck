<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;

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
        return $this->of(Gate::person($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function of(Person $person): array
    {
        return [
            'name' => $this->panel->name,
            'person' => ['id' => $person->id, 'name' => $person->name],
            'menu' => $this->panel->menu(Given::to($person, $this->access), $this->access),
        ];
    }
}
