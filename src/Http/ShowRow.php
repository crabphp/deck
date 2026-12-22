<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Database\Field;
use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Panel;
use Crab\Http\HttpException;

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
        $described = $this->panel->resource($resource);
        if (
            $described === null
            || $described->infolist->isEmpty()
            || !$this->access->may($person, 'see', $described->resource, null)
        ) {
            throw new HttpException(404, 'There is no such page.');
        }
        $id = $described->model->key?->type === Field::INT ? filter_var($key, FILTER_VALIDATE_INT) : $key;
        $row = $id === false ? null : $described->infolist->read($described->model->model, $id);
        if ($row === null || !$this->access->may($person, 'see', $described->resource, $row)) {
            throw new HttpException(404, "There is no {$described->one} with this key.");
        }
        return [
            'title' => "{$described->one} {$key}",
            'blocks' => $described->infolist->draw($row, $person),
        ];
    }
}
