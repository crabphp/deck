<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Action\Act;
use Crab\Deck\Given;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Place;
use Crab\Deck\Resource;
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
    private ?Resource $resource = null;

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
     * How many blocks stand beside one another where there is room.
     */
    public function columns(int $columns): static
    {
        return $this->with('columns', $columns);
    }

    /**
     * Closed until someone opens it. It needs a title to be opened by.
     */
    public function closed(bool $closed = true): static
    {
        return $this->with('closed', $closed);
    }

    /**
     * What can be done to the row, beside what is in the section. It is for the page of a row.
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
        $copy = parent::prepare($place);
        if ($this->acts === []) {
            return $copy;
        }
        if ($place->listed === null || $place->live || $place->once !== null) {
            throw $place->mistake("{$this->named()} has actions(), which are for the page of a row.");
        }
        $copy->acts = Table::prepared($this->acts, $place->pageActions());
        $copy->resource = $place->listed->resource;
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
        $acts = $row instanceof Model ? Infolist::drawActs($this->acts, $row, $given, $this->resource) : [];
        return [
            'title' => $this->title === '' ? null : $this->title,
            'columns' => $this->option('columns'),
            'closed' => $this->option('closed'),
            'actions' => $acts === [] ? null : $acts,
        ];
    }
}
