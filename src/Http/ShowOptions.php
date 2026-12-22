<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;
use Crab\Deck\Refused;

/**
 * What a select or a filter offers that is searched.
 */
final readonly class ShowOptions
{
    private const int LONGEST_SEARCH = 200;

    public function __construct(
        private Finder $finder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $sent = $request->getQueryParams();
        $person = Gate::person($request);
        $ofFilter = isset($sent['filter']);
        [$field, $search] = [$sent[$ofFilter ? 'filter' : 'field'] ?? null, $sent['q'] ?? ''];
        if (!is_string($field) || !is_string($search) || !mb_check_encoding($field . $search, 'UTF-8')) {
            throw new Refused('Options are asked for by their "field" or "filter", with "q" to search for.');
        }
        if (mb_strlen($search) > self::LONGEST_SEARCH) {
            throw new Refused('A search has at most ' . self::LONGEST_SEARCH . ' characters.');
        }
        if ($ofFilter) {
            $found = $this->finder->filter(Spot::ofList($sent), $field, $person)->found(trim($search));
            return ['options' => $found ?? throw new Refused('This filter is not searched.')];
        }
        $form = $this->finder->form(Spot::of($sent), $person);
        return ['options' => $form->form->options($field, trim($search), $form->given)];
    }
}
