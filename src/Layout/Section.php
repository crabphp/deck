<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Action\Act;
use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Page;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Show\Show;
use Crab\Deck\Table\Table;
use Crab\Tide\Model;

/**
 * Blocks that belong together, under a title or none:
 *
 *     Section::make('Technical details')->closed()->columns(4)->schema(Text::make('id'), Text::make('slug')->mono())
 */
final class Section extends Group
{
    /**
     * @var list<Act>
     */
    private array $acts = [];
    private Resource|Page|null $on = null;

    /**
     * @var class-string<Model>|null
     */
    private ?string $model = null;

    private function __construct(
        private readonly string $title,
    ) {}

    public static function make(string $title = ''): self
    {
        return new self($title);
    }

    public function is(): string
    {
        return 'section';
    }

    /**
     * A sentence under its title.
     */
    public function text(string|\Closure $text): static
    {
        return $this->with('text', $text);
    }

    /**
     * How many blocks stand beside one another where there is room.
     */
    public function columns(int $columns): static
    {
        return $this->with('columns', $columns);
    }

    /**
     * Its values are short, such as numbers and dates, and stand in boxes beside one another, three in a line.
     */
    public function facts(bool $facts = true): static
    {
        return $this->with('facts', $facts);
    }

    /**
     * Closed until someone opens it. It needs a title to be opened by.
     */
    public function closed(bool $closed = true): static
    {
        return $this->with('closed', $closed);
    }

    /**
     * What can be done beside what is in the section: to the row on the page of one, and to none on any other page.
     */
    public function actions(Act ...$actions): static
    {
        $copy = clone $this;
        $copy->acts = array_values($actions);
        return $copy;
    }

    /**
     * @internal
     * @return list<Act>
     */
    public function acts(): array
    {
        return $this->acts;
    }

    public function prepare(Place $place): static
    {
        if ($this->option('closed', false) === true && $this->title === '') {
            throw $place->mistake(
                'a closed Section has no title to open it by; give it one, Section::make(\'Details\').',
            );
        }
        Columns::check($this->option('columns', 1), $place, $this->named());
        if ($this->option('facts', false) === true) {
            $others = array_filter($this->blocks(), static fn(Block $block): bool => !$block instanceof Show);
            if ($others !== []) {
                throw $place->mistake(
                    "{$this->named()} is of facts(), which are values alone; put "
                    . reset($others)->named()
                    . ' in another.',
                );
            }
        }
        $copy = parent::prepare($place);
        if ($this->acts === []) {
            return $copy;
        }
        $copy->on = $place->page ?? $place->listed?->resource;
        if ($copy->on === null || $place->live || $place->once !== null) {
            throw $place->mistake("{$this->named()} has actions(), which are for a page and not for a form.");
        }
        $copy->acts = Table::prepared($this->acts, $place->pageActions());
        $copy->model = $place->model?->model;
        return $copy;
    }

    public function named(): string
    {
        return $this->title === '' ? 'Section' : "Section \"{$this->title}\"";
    }

    protected function describe(Given $given): array
    {
        $row = $this->model === null ? null : $given->typed($this->model);
        $acts = Infolist::drawActs($this->acts, $row instanceof Model ? $row : null, $given, $this->on);
        return [
            'title' => $this->title === '' ? null : $this->title,
            'text' => $this->value('text', $given),
            'columns' => $this->option('columns'),
            'closed' => $this->option('closed'),
            'facts' => $this->option('facts'),
            'actions' => $acts === [] ? null : $acts,
        ];
    }
}
