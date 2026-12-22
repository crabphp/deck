<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Refused;
use Crab\Deck\Show\Icons;
use Crab\Deck\Table\Asked;

/**
 * A page that is about no one row.
 */
final readonly class ShowPage
{
    public function __construct(
        private Finder $finder,
        private Icons $icons,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $page, Request $request): array
    {
        $person = Gate::person($request);
        $described = $this->finder->page($page, $person);
        $asked = Asked::of($request);
        if ($asked->search !== '' || $asked->sort !== null || $asked->after !== null) {
            throw new Refused('A page has filters, and is neither searched nor sorted.');
        }
        return $this->icons->with($described->draw($asked->filters, $this->finder->given($person)), $described->icons);
    }
}
