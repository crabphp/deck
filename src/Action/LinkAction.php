<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Given;
use Crab\Deck\Page;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Show\Address;
use Crab\Tide\Model;

/**
 * Leads somewhere, and does nothing itself:
 *
 *     LinkAction::make('Open as player')->url(fn (Player $player): string => ...)->newTab()
 *
 * A file to download is one of these too. What gives no address leaves the action out.
 */
class LinkAction extends Act
{
    /**
     * An address under the panel's, "/r/players/7" or Players::to(7), or a whole one.
     */
    public function url(string|\Closure $url): static
    {
        return $this->with('url', $url);
    }

    public function newTab(bool $newTab = true): static
    {
        return $this->with('newTab', $newTab);
    }

    public function forRow(Given $given, Resource|Page $on, Model $row): ?array
    {
        $has = parent::forRow($given, $on, $row);
        return $has !== null && !$has['off'] && $has['link'] === null ? null : $has;
    }

    public function head(Given $given, Resource|Page $on): ?array
    {
        $head = parent::head($given, $on);
        // What leads nowhere is not there, unless it is only for now.
        return $this->model === null && !isset($head['link']) && $this->isOn($given) ? null : $head;
    }

    protected function link(Given $given, ?Model $row): ?string
    {
        $url = $this->value('url', $given);
        return $url === null ? null : Address::ofLink((string) $url);
    }

    protected function describe(Given $given): array
    {
        return [
            'link' => $this->model === null && $this->isOn($given) ? $this->link($given, null) : null,
            'newTab' => $this->option('newTab'),
        ];
    }

    protected function check(Place $place): void
    {
        if ($this->at === self::BULK) {
            throw $place->mistake("{$this->named()} leads to one address, and several rows have several.");
        }
        if ($this->option('url') === null && static::class === self::class) {
            throw $place->mistake("{$this->named()} leads nowhere; say where with url().");
        }
    }
}
