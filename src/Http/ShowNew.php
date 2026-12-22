<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;

/**
 * An empty form, for a new row of a resource.
 */
final readonly class ShowNew
{
    public function __construct(
        private Finder $finder,
        private ShowEdit $forms,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, Request $request): array
    {
        $form = $this->finder->form(new Spot($resource), Gate::person($request));
        return [
            'title' => 'New ' . mb_strtolower($form->listed->one ?? ''),
            ...$this->forms->opened($form, 'Create'),
            'actions' => [],
        ];
    }
}
