<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Action;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\OpenForm;
use Crab\Http\HttpException;

/**
 * The dialog of an action: what it asks, and its form, if it has one.
 */
final readonly class ShowAct
{
    public function __construct(
        private Finder $finder,
        private ShowEdit $forms,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $spot = Spot::of($request->getQueryParams());
        $found = $this->finder->action($spot, Gate::person($request));
        $action = $found->act;
        if (!$action instanceof Action) {
            throw new HttpException(404, 'There is no such action here.');
        }
        $given = $this->finder->with($found);
        $dialog = $action->dialog($given);
        // One that only asks has a form without fields, so that all dialogs are alike.
        $form = new OpenForm($action->form() ?? new Form(), $given, $spot, $found->listed(), null);
        return [...$dialog, ...$this->forms->opened($form, $dialog['button'], $action->filled($given))];
    }
}
