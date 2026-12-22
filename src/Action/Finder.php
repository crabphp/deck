<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Access;
use Crab\Deck\DescribedResource;
use Crab\Deck\Form\OpenForm;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Deck\Refused;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\Table;
use Crab\Http\HttpException;
use Crab\Tide\Model;

/**
 * Finds what the browser names in what is described for this person: a
 * resource, a row, an action, a form. What may not be seen is answered as what is not there.
 *
 * @internal
 */
final readonly class Finder
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    public function given(Person $person): Given
    {
        return Given::to($person, $this->access);
    }

    public function resource(string $name, Person $person): DescribedResource
    {
        $described = $this->panel->resource($name);
        if ($described === null || !$this->access->may($person, 'see', $described->resource, null)) {
            throw new HttpException(404, 'There is no such page.');
        }
        return $described;
    }

    public function row(DescribedResource $described, string $key, Given $given): Model
    {
        return (
            $described->find($key, $given) ?? throw new HttpException(
                404,
                'There is no ' . mb_strtolower($described->one) . ' with this key.',
            )
        );
    }

    /**
     * An action where it stands, when this person has it there at all.
     */
    public function action(Spot $spot, Person $person): Found
    {
        $page = $this->resource($spot->resource, $person);
        $given = $this->given($person);
        $name = (string) $spot->action;
        if ($spot->at === Act::PAGE) {
            $row = $this->row($page, (string) $spot->key, $given);
            $act = $page->infolist->action($name, $row, $given);
            $table = null;
        } else {
            [$table, $given] = $this->table($page, $spot, $given);
            $act = $table->action((string) $spot->at, $name);
        }
        $found = $act === null ? null : new Found($act, $spot, $given, $page, $table);
        if ($found === null || $act?->head($given, $found->listed()->resource) === null) {
            throw new HttpException(404, 'There is no such action here.');
        }
        return $found;
    }

    /**
     * The form that is meant, ready to be opened, changed or saved.
     */
    public function form(Spot $spot, Person $person): OpenForm
    {
        if ($spot->action !== null) {
            return $this->formOf($this->action($spot, $person));
        }
        $described = $this->resource($spot->resource, $person);
        $given = $this->given($person);
        $do = $spot->key === null ? 'create' : 'edit';
        $row = $spot->key === null ? null : $this->row($described, $spot->key, $given);
        if (
            $described->form->isEmpty()
            || !in_array($do, $described->resource->can, true)
            || !$this->access->may($person, $do, $described->resource, $row)
        ) {
            throw new HttpException(404, 'There is no such form.');
        }
        return new OpenForm($described->form, $given, $spot, $described->listed, $row);
    }

    public function formOf(Found $found): OpenForm
    {
        $form = $found->act->form();
        if ($form === null) {
            throw new HttpException(404, 'There is no such form.');
        }
        return new OpenForm($form, $this->with($found), $found->spot, $found->listed(), null);
    }

    /**
     * What an action's form and words are given: the row too, when it is on one and may be used for it.
     */
    public function with(Found $found): Given
    {
        if (!in_array($found->spot->at, [Act::ROW, Act::PAGE], true)) {
            return $found->given;
        }
        $key = $found->spot->key ?? throw new Refused('This action is about one row; say which.');
        $row = $found->rows([$key])[$key] ?? throw new HttpException(
            404,
            'There is no ' . mb_strtolower($found->listed()->one) . ' with this key.',
        );
        $given = $found->given->with($row);
        if ($found->act->forRow($given, $found->listed()->resource, $row) === null) {
            throw new HttpException(409, Doer::GONE);
        }
        return $given;
    }

    /**
     * @return array{Table, Given} The table, and what is given there: in a list inside a page, the row it stands on too.
     */
    private function table(DescribedResource $page, Spot $spot, Given $given): array
    {
        if ($spot->part === null) {
            return [$page->table, $given];
        }
        $owner = $this->row($page, (string) $spot->owner, $given);
        $part = $page->infolist->part($spot->part, $owner, $given);
        return (
            $part instanceof Related
                ? [$part->shownTable(), $given->with($owner)]
                : throw new HttpException(404, 'There is no such list on this page.')
        );
    }
}
