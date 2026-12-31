<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Deck\Show\Address;
use Crab\Deck\Show\Icons;

/**
 * What stands around every screen: the panel's name, who this is, and the menu.
 */
final readonly class ShowPanel
{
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
        return $this->of(Gate::person($request));
    }

    /**
     * @return array<string, mixed>
     */
    public function of(Person $person): array
    {
        $given = Given::to($person, $this->access);
        $icons = [];
        foreach ($this->panel->icons($given, $this->access) as $name => $_) {
            $icons[$name] = $this->icons->drawing($name);
        }
        $picture = $person->picture === null ? null : Address::ofImage($person->picture);
        return [
            'name' => $this->panel->name,
            'person' => [
                'id' => $person->id,
                'name' => $person->name,
                ...($picture === null ? [] : ['picture' => $picture]),
            ],
            'menu' => $this->panel->menu($given, $this->access),
            'icons' => (object) $icons,
        ];
    }
}
