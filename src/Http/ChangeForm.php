<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Panel;
use Crab\Validation\Data;
use Crab\Validation\Fields;
use Crab\Validation\RejectUnknown;

/**
 * A live field of a form changed. Nothing is kept of the form between
 * requests: the browser sends all of it, and each name in it is checked
 * against what is described for this person.
 */
final readonly class ChangeForm
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(
        Request $request,
        #[
            RejectUnknown,
            Fields([
                'resource' => 'string',
                'turn' => 'int',
                'values' => 'array',
                'changed' => [['string']],
                'byHand' => [['string']],
            ]),
        ]
        Data $change,
    ): array {
        $person = Gate::person($request);
        $described = ShowNew::form($this->panel, $this->access, $person, $change->resource);
        return [
            // Which question this answers, so that the browser can drop an answer that is no longer the last.
            'turn' => $change->turn,
            ...$described->form->change($person, $change->values, $change->changed, $change->byHand),
        ];
    }
}
