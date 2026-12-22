<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Form\Form;
use Crab\Deck\FromModel;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Sign;
use Crab\Deck\Table\Owner;

/**
 * Makes a new row. A resource whose $can has "create" puts it in the head
 * of its table by itself, where it leads to the resource's form.
 *
 * In a related list, or with a schema() of its own, it opens the form in a
 * dialog instead, and what is made there belongs to the row the list stands
 * on: which one that is, is neither asked nor sent. run() makes it in a way of your own.
 */
class CreateAction extends Action
{
    private ?string $address = null;
    private ?Owner $owner = null;
    private string $one = '';

    public static function make(string $name = 'create'): static
    {
        return parent::make($name)->mark(Sign::Plus);
    }

    public function does(): string
    {
        return 'create';
    }

    public function prepare(Place $place): static
    {
        $listed = $place->listed;
        $one = mb_strtolower($listed->one ?? 'row');
        $labelled = $this->option('label') === null ? $this->label("New {$one}") : $this;
        $asked = $this->option('confirm') === null
            ? $labelled->confirm($labelled->option('label'), null, 'Create')
            : $labelled;
        $copy = $asked->made($place);
        $copy->one = $listed->one ?? 'Row';
        $copy->owner = $place->owner;
        $copy->address = $copy->form === null ? $listed?->address() . '/new' : null;
        return $copy;
    }

    public function dialog(Given $given): array
    {
        $dialog = parent::dialog($given);
        $whose = $this->owner?->titleOf($given);
        // The form does not ask whose it is, so it is said.
        return isset($dialog['text']) || $whose === null ? $dialog : [...$dialog, 'text' => "For {$whose}."];
    }

    public function message(Given $given): string
    {
        return parent::message($given) ?? "{$this->one} created";
    }

    protected function performed(Given $given, Doing $doing): Done
    {
        $form = $this->form;
        $filled = $doing->filled;
        if ($form === null || $filled === null) {
            throw new \LogicException("{$this->named()} was run without its form.");
        }
        $row = $doing->saver->save($doing->listed, $form, $filled, $given, null, $this->owner);
        return $this->owner === null ? Done::to($doing->listed->to($row)) : new Done();
    }

    protected function described(Place $place, array $blocks): ?Form
    {
        $listed = $place->listed ?? throw $place->mistake("{$this->named()} makes a row, and there are none here.");
        if ($this->option('run') !== null) {
            return parent::described($place, $blocks);
        }
        if ($blocks === []) {
            $listed->mustBeAble('create', $place, $this->named());
            if ($place->owner === null) {
                return null;
            }
        }
        $form = $blocks === [] ? $listed->resource->form(new Form()) : new Form()->schema(...$blocks);
        if ($form->isEmpty()) {
            $form = new FromModel($listed->model)->form($form);
        }
        return $form->without($place->owner?->fixed() ?? [])->prepare($place->in(
            "{$place->in}, {$this->named()}",
        )->form($place->types, $listed->model));
    }

    protected function describe(Given $given): array
    {
        return (
            $this->address === null ? parent::describe($given) : ['link' => $this->isOn($given) ? $this->address : null]
        );
    }

    protected function check(Place $place): void
    {
        if ($this->at !== self::HEADER) {
            throw $place->mistake("{$this->named()} makes a new row, so it stands in headerActions().");
        }
        if ($this->isQueued()) {
            throw $place->mistake(
                "{$this->named()} is queued(), and whoever makes a row waits for it; leave that out.",
            );
        }
        if ($place->related && $place->owner === null && $this->option('run') === null) {
            throw $place->mistake(
                "{$this->named()} cannot say whose the new row is, as the list is of no relation; say how it is made with run(), or leave it out with headerActions().",
            );
        }
    }

    private function made(Place $place): static
    {
        return parent::prepare($place);
    }
}
