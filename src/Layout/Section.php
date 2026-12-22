<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Given;
use Crab\Deck\Place;

/**
 * Blocks that belong together, under a title or none:
 *
 *     Section::make('Technical details')->closed()->columns(4)->schema(Text::make('id'), Text::make('slug')->mono())
 */
final class Section extends Group
{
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

    public function prepare(Place $place): static
    {
        if ($this->option('closed', false) === true && $this->title === '') {
            throw $place->mistake(
                'a closed Section has no title to open it by; give it one, Section::make(\'Details\').',
            );
        }
        Columns::check($this->option('columns', 1), $place, $this->named());
        return parent::prepare($place);
    }

    public function named(): string
    {
        return $this->title === '' ? 'Section' : "Section \"{$this->title}\"";
    }

    protected function describe(Given $given): array
    {
        return [
            'title' => $this->title === '' ? null : $this->title,
            'columns' => $this->option('columns'),
            'closed' => $this->option('closed'),
        ];
    }
}
