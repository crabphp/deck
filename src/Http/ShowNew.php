<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\DescribedResource;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Http\HttpException;

/**
 * An empty form, for a new row of a resource.
 */
final readonly class ShowNew
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, Request $request): array
    {
        $person = Gate::person($request);
        $described = self::form($this->panel, $this->access, $person, $resource);
        $form = $described->form->open($person);
        return [
            'title' => 'New ' . mb_strtolower($described->one),
            'blocks' => $form['blocks'],
            'form' => [
                'resource' => $described->name,
                'button' => 'Create',
                'values' => $form['values'],
                'state' => $form['state'],
            ],
            'actions' => [],
        ];
    }

    /**
     * The resource, when it has a form for a new row that this person may fill in.
     *
     * @internal
     */
    public static function form(Panel $panel, Access $access, Person $person, string $resource): DescribedResource
    {
        $described = $panel->resource($resource);
        if (
            $described === null
            || $described->form->isEmpty()
            || !in_array('create', $described->resource->can, true)
            || !$access->may($person, 'create', $described->resource, null)
        ) {
            throw new HttpException(404, 'There is no such form.');
        }
        return $described;
    }
}
