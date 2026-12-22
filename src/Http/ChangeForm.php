<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\Refused;

/**
 * A live field of a form changed. Nothing is kept of the form between
 * requests: the browser sends all of it, and each name in it is checked
 * against what is described for this person.
 */
final readonly class ChangeForm
{
    public function __construct(
        private Finder $finder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $sent = Body::of($request, [
            'resource',
            'page',
            'on',
            'key',
            'action',
            'at',
            'owner',
            'part',
            'turn',
            'values',
            'changed',
            'byHand',
        ]);
        if (!is_int($sent['turn'] ?? null)) {
            throw new Refused('"turn" takes the number of the question.');
        }
        $form = $this->finder->form(Spot::of($sent), Gate::person($request));
        $changed = $form->form->change(
            $form->given,
            Body::values($sent),
            Body::names($sent, 'changed'),
            Body::names($sent, 'byHand'),
            $form->spot->key === null || $form->spot->action !== null,
        );
        // Which question this answers, so that the browser can drop an answer that is no longer the last.
        return ['turn' => $sent['turn'], ...$changed];
    }
}
