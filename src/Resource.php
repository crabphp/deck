<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Table\Table;
use Crab\Tide\Model;

/**
 * A model in the panel: how its rows are listed, how one is shown, and how
 * one is filled in. A part that is left out is made from the model.
 *
 *     final class Users extends Resource
 *     {
 *         public string $model = User::class;
 *
 *         public function table(Table $table): Table
 *         {
 *             return $table->columns(Text::make('name')->searchable(), Text::make('plan')->badge());
 *         }
 *     }
 *
 * Four more methods are read when a resource has them. They are given what
 * they name by its type, services included, so they are not declared here:
 *
 *     public function query(UserQuery $users): UserQuery      which rows there are at all
 *     public function title(User $user): string               what one is called, in place of $title
 *     public function badge(TicketQuery $tickets): int        the number in the menu, when it is not 0
 *     public function saving(array $values, State $state, Person $person): array
 *                                                             what is written, with what nobody fills in
 *
 * One that is close to these names and is none of them is taken for a
 * misspelling, and the server does not start.
 *
 * It is made once a worker and asked for each part once, and what it
 * answers is kept for every request. So it holds no request, person or row,
 * and its constructor takes nothing: services are given to its closures.
 */
abstract class Resource
{
    /**
     * @var class-string<Model>
     */
    public string $model;

    /**
     * What its rows are called together, in the menu; made from the class's name when empty.
     */
    public string $label = '';

    /**
     * What one row is called in "New ..." and "Delete this ...?", such as "News post"; made from the model's name when
     * empty.
     */
    public string $one = '';

    /**
     * Whether it is in the menu. One that is not is seen in the related lists that show it, and at its address.
     */
    public bool $menu = true;

    /**
     * Whether the search over everything looks for its rows too, in what its table says is searchable. Say no where the
     * table is so large that looking through it at each word would be felt.
     */
    public bool $inSearch = true;

    /**
     * The property that says what one row is called. The model's own "name" or "title" when empty.
     */
    public string $title = '';

    /**
     * The heading it stands under in the menu; none when empty.
     */
    public string $group = '';

    /**
     * Its icon in the menu, by its name among Hugeicons' free ones; none when empty: "user-group".
     */
    public string $mark = '';

    /**
     * What can be done to a row besides looking at it: "create", "edit", "delete". The buttons for it are there by
     * themselves, and Access::may() is asked for each person and row.
     *
     * @var list<string>
     */
    public array $can = [];

    /**
     * The page of a row, for link(), rowLink() and Done: Players::to($game->player_id).
     */
    final public static function to(int|string $key): string
    {
        return (
            '/r/' . Panel::slug(new \ReflectionClass(static::class)->getShortName()) . '/' . rawurlencode((string) $key)
        );
    }

    public function table(Table $table): Table
    {
        return $table;
    }

    public function form(Form $form): Form
    {
        return $form;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist;
    }
}
