<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Mark;
use Crab\Tide\Model;

/**
 * Deletes a row, or each of several, after asking. A resource whose $can has
 * "delete" puts it on a row's page by itself; put it in bulkActions() for many.
 *
 * run() deletes in a way of your own.
 */
class DeleteAction extends Action
{
    private string $one = '';
    private string $many = '';

    public static function make(string $name = 'delete'): static
    {
        return parent::make($name)->mark(Mark::Trash)->danger();
    }

    public function does(): string
    {
        return 'delete';
    }

    public function prepare(Place $place): static
    {
        $listed = $place->listed;
        $asked = $this;
        if ($this->option('confirm') === null) {
            $what = $place->at === self::BULK
                ? 'the chosen ' . mb_strtolower($listed->label ?? 'rows')
                : 'this ' . mb_strtolower($listed->one ?? 'row');
            $asked = $this->confirm("Delete {$what}?", 'This cannot be undone.');
        }
        $copy = $asked->confirmed($place);
        $copy->one = $listed->one ?? 'Row';
        $copy->many = $listed->label ?? 'Rows';
        return $copy;
    }

    public function message(Given $given): string
    {
        return parent::message($given) ?? "{$this->one} deleted";
    }

    public function counted(string $label, int $done, int $of, string $what): string
    {
        return $done === $of ? "Deleted {$done} {$what}." : "Deleted {$done} of {$of} {$what}.";
    }

    protected function performed(Given $given, Doing $doing): null
    {
        $row = $given->typed($this->model ?? throw new \LogicException("{$this->named()} was run without a row."));
        if ($row instanceof Model) {
            $doing->saver->delete($row, $doing->listed, $given, $doing->form);
        }
        return null;
    }

    protected function check(Place $place): void
    {
        parent::check($place);
        if ($this->at === self::HEADER) {
            throw $place->mistake("{$this->named()} is about rows, and there is none in a table's head.");
        }
        $place->listed?->mustBeAble('delete', $place, $this->named());
    }

    private function confirmed(Place $place): static
    {
        return parent::prepare($place);
    }
}
