<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Given;
use Crab\Deck\Place;

/**
 * A setting of a list that is often wanted, by a name. It stands over the list as a tab:
 *
 *     $table->views(
 *         View::make('All players'),
 *         View::make('Paying')->filter('plan', ['plus', 'pro']),
 *         View::make('Waiting longest')->filter('is_open', true)->sort('created_at'),
 *     )
 *
 * One of which nothing is said is the list as it is at first, with the defaults of its filters. An empty filter takes
 * such a default off: ->filter('is_open', null). People keep views of their own beside these, in their browser.
 */
final readonly class View
{
    /**
     * @param array<string, mixed> $filters By the filters' names.
     * @param string|null $sort As the address has it, "-name" for the largest first.
     */
    private function __construct(
        public string $label,
        private array $filters = [],
        private ?string $sort = null,
        private string $search = '',
    ) {}

    public static function make(string $label): self
    {
        return new self($label);
    }

    /**
     * @param mixed $value What the filter takes: one of its options or a list of them, true or false, or null for nothing.
     */
    public function filter(string $name, mixed $value): self
    {
        return new self($this->label, [...$this->filters, $name => $value], $this->sort, $this->search);
    }

    /**
     * @param string $column One of the list's that can be sorted by.
     * @param string $direction "asc" or "desc".
     */
    public function sort(string $column, string $direction = 'asc'): self
    {
        if ($direction !== 'asc' && $direction !== 'desc') {
            throw new \LogicException(
                "The view \"{$this->label}\" is sorted \"{$direction}\"; say \"asc\" or \"desc\".",
            );
        }
        return new self($this->label, $this->filters, ($direction === 'desc' ? '-' : '') . $column, $this->search);
    }

    public function search(string $words): self
    {
        return new self($this->label, $this->filters, $this->sort, trim($words));
    }

    /**
     * Refuses what the list does not have, when the server starts.
     *
     * @internal
     * @param list<string> $sorts The columns the list can be sorted by.
     */
    public function check(Filters $filters, array $sorts, Place $place): void
    {
        if (trim($this->label) === '') {
            throw $place->mistake('a view has no name; give it one, View::make(\'Paying\').');
        }
        $unknown = array_diff(array_keys($this->filters), $filters->names());
        if ($unknown !== []) {
            throw $place->mistake(
                "the view \"{$this->label}\" is set to a filter \""
                . reset($unknown)
                . '", which the table does not have.',
            );
        }
        if ($this->sort !== null && !in_array(ltrim($this->sort, '-'), $sorts, true)) {
            throw $place->mistake(
                "the view \"{$this->label}\" is sorted by \""
                . ltrim($this->sort, '-')
                . '", which is no sortable() column.',
            );
        }
    }

    /**
     * What the list is asked for this view, or null when it needs a filter or a column this person does not have.
     *
     * @internal
     * @param list<string> $sorts Those of this person.
     */
    public function asked(Filters $filters, array $sorts, Given $given): ?Asked
    {
        if ($this->sort !== null && !in_array(ltrim($this->sort, '-'), $sorts, true)) {
            return null;
        }
        $written = [];
        foreach ($this->filters as $name => $value) {
            $filter = $filters->named($name, $given);
            if ($filter === null) {
                return null;
            }
            $written[$name] = $filter->written($value);
        }
        return new Asked($this->search, $this->sort, $written);
    }
}
