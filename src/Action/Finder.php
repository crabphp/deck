<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Access;
use Crab\Deck\DescribedPage;
use Crab\Deck\DescribedResource;
use Crab\Deck\Form\OpenForm;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Deck\Refused;
use Crab\Deck\Table\Part;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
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

    public function page(string $name, Person $person): DescribedPage
    {
        $described = $this->panel->page($name);
        // One that may not be seen is answered as one that is not there.
        if ($described === null || !$this->access->may($person, 'see', $described->page, null)) {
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
        $given = $this->given($person);
        $name = (string) $spot->action;
        if ($spot->page !== null) {
            $page = $this->page($spot->page, $person);
            $given = $page->given($spot->on, $given);
            $table = $spot->part === null ? null : $this->listOf($page->part($spot->part, $given));
            $act = $table === null ? $page->action($name, $given) : $table->action((string) $spot->at, $name);
            return $this->found($act, $spot, $given, $page, $table);
        }
        $page = $this->resource((string) $spot->resource, $person);
        if ($spot->at === Act::PAGE) {
            $row = $this->row($page, (string) $spot->key, $given);
            $act = $page->infolist->action($name, $row, $given);
            $table = null;
        } else {
            [$table, $given] = $this->table($page, $spot, $given);
            $act = $table->action((string) $spot->at, $name);
        }
        return $this->found($act, $spot, $given, $page, $table);
    }

    private function found(
        ?Act $act,
        Spot $spot,
        Given $given,
        DescribedResource|DescribedPage $page,
        ?Table $table,
    ): Found {
        $found = $act === null ? null : new Found($act, $spot, $given, $page, $table);
        if ($found === null || $act?->head($given, $found->on()) === null) {
            throw new HttpException(404, 'There is no such action here.');
        }
        return $found;
    }

    /**
     * A filter of a list that is searched on the server.
     */
    public function filter(Spot $spot, string $name, Person $person): SelectFilter
    {
        $given = $this->given($person);
        if ($spot->page !== null) {
            $page = $this->page($spot->page, $person);
            $given = $page->given($spot->on, $given);
            $table = $this->listOf($page->part((string) $spot->part, $given));
        } else {
            [$table, $given] = $this->table($this->resource((string) $spot->resource, $person), $spot, $given);
        }
        $filter = $table->filter($name, $given);
        return $filter instanceof SelectFilter
            ? $filter
            : throw new Refused('This list has no filter ' . Refused::quoted($name) . ' to search in.');
    }

    /**
     * Which of these rows are there and are not this person's to see, though they once were: what was said of them is not
     * said again. A row that is deleted hides nothing.
     *
     * @param list<string> $keys
     * @return list<string>
     * @throws HttpException when they may not see the page, or the list on it.
     */
    public function hides(Spot $spot, Person $person, array $keys): array
    {
        $given = $this->given($person);
        if ($spot->page !== null) {
            $page = $this->page($spot->page, $person);
            $given = $page->given($spot->on, $given);
            $table = $spot->part === null ? null : $this->listOf($page->part($spot->part, $given));
            $source = $table?->source();
        } else {
            $page = $this->resource((string) $spot->resource, $person);
            [$table, $given] = $this->table($page, $spot, $given);
            $source = $spot->part === null ? $page->source : $table->source();
        }
        $ids = $source === null
            ? []
            : array_filter(array_map($source->key(...), $keys), static fn(mixed $id): bool => $id !== null);
        if ($source === null || $ids === []) {
            return [];
        }
        $ids = array_values($ids);
        $key = $source->key->column;
        $seen = $source->start($given)->whereIn($key, $ids)->get();
        $left = array_diff($ids, array_map($source->keyOf(...), $seen));
        $there = $left === [] ? [] : $source->model->model::query()->whereIn($key, array_values($left))->get();
        return array_map(static fn(Model $row): string => (string) $source->keyOf($row), $there);
    }

    /**
     * The form that is meant, ready to be opened, changed or saved.
     */
    public function form(Spot $spot, Person $person): OpenForm
    {
        if ($spot->action !== null) {
            return $this->formOf($this->action($spot, $person));
        }
        if ($spot->resource === null) {
            throw new HttpException(404, 'There is no such form.');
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
        return new OpenForm($form, $this->with($found), $found->spot, null, null);
    }

    /**
     * What an action's form and words are given: the row too, when it is on one and may be used for it.
     */
    public function with(Found $found): Given
    {
        if ($found->isOfNone() || $found->spot->at === Act::BULK) {
            return $found->given;
        }
        $key = $found->spot->key ?? throw new Refused('This action is about one row; say which.');
        $row = $found->rows([$key])[$key] ?? throw new HttpException(
            404,
            'There is no ' . mb_strtolower($found->listed()->one) . ' with this key.',
        );
        $given = $found->given->with($row);
        if ($found->act->forRow($given, $found->on(), $row) === null) {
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
        return [$this->listOf($page->infolist->part($spot->part, $owner, $given)), $given->with($owner)];
    }

    private function listOf(?Part $part): Table
    {
        return $part instanceof Related
            ? $part->shownTable()
            : throw new HttpException(404, 'There is no such list on this page.');
    }
}
