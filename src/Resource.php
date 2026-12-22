<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Tide\Model;

/**
 * A model in the panel: how one row is shown, and how one is filled in.
 *
 *     final class Users extends Resource
 *     {
 *         public string $model = User::class;
 *
 *         public function infolist(Infolist $infolist): Infolist
 *         {
 *             return $infolist->schema(Text::make('name')->big(), Text::make('plan')->badge());
 *         }
 *     }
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
     * What can be done to a row besides looking at it: "create", "edit", "delete".
     *
     * @var list<string>
     */
    public array $can = [];

    public function form(Form $form): Form
    {
        return $form;
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist;
    }
}
