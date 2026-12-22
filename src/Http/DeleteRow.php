<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Action\Finder;
use Crab\Deck\Changed;
use Crab\Deck\Form\Saver;
use Crab\Deck\Tell;
use Crab\Http\HttpException;

/**
 * Deletes a row.
 */
final readonly class DeleteRow
{
    public function __construct(
        private Finder $finder,
        private Access $access,
        private Saver $saver,
        private Tell $tell,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, string $key, Request $request): array
    {
        $person = Gate::person($request);
        $described = $this->finder->resource($resource, $person);
        $given = $this->finder->given($person);
        $row = $this->finder->row($described, $key, $given);
        if (
            !in_array('delete', $described->resource->can, true)
            || !$this->access->may($person, 'delete', $described->resource, $row)
        ) {
            throw new HttpException(404, 'There is no such action here.');
        }
        $title = $described->listed->titleOf($row, $given);
        $id = $described->listed->keyOf($row);
        $this->saver->delete($row, $described->listed, $given, $described->form);
        $this->tell->say(new Changed($person, 'delete', $described->resource::class, $id, $title));
        return ['message' => "{$described->one} deleted", 'to' => $described->listed->address()];
    }
}
