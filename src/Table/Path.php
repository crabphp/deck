<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Query;
use Crab\Tide\Description;
use Crab\Tide\ModelQuery;
use Crab\Tide\RelationKind;

/**
 * The value at the end of a path such as "player.name", as the database
 * finds it: a query inside another, so that rows can be searched and put in
 * order by what another table holds without joining it.
 *
 * @internal
 */
final class Path
{
    /**
     * Whether the path ends in a column or a count of the same database, so that one query can use it.
     */
    public static function within(Description $model, string $path): bool
    {
        $database = $model->database;
        $steps = explode('.', $path);
        $last = array_pop($steps);
        foreach ($steps as $step) {
            $related = $model->relations[$step]->related ?? null;
            if ($related === null) {
                return false;
            }
            $model = Description::of($related);
        }
        return $model->database === $database && (isset($model->columns[$last]) || isset($model->counts[$last]));
    }

    /**
     * What names the value in the query: its column, or a query in it.
     */
    public static function in(ModelQuery $query, Description $model, string $path): string|Query
    {
        $steps = explode('.', $path);
        $last = (string) array_pop($steps);
        return $steps === []
            ? $query->qualifier . '.' . $model->columns[$last]->column
            : self::value($query, $model, $query->qualifier, $steps, $last, 1);
    }

    /**
     * @param non-empty-list<string> $steps
     */
    private static function value(
        ModelQuery $query,
        Description $model,
        string $of,
        array $steps,
        string $last,
        int $depth,
    ): Query {
        $relation = $model->relations[array_shift($steps)];
        $related = Description::of(
            $relation->related ?? throw new \LogicException("{$relation->name} is of many models."),
        );
        $keys = $relation->keys();
        $as = "deck_{$depth}";
        $value = $query->connection->table($related->table, $as)->whereColumn(
            "{$as}.{$keys->foreign}",
            '=',
            "{$of}.{$keys->local}",
        );
        if ($keys->type !== null) {
            $value->where("{$as}.{$keys->type}", $keys->morph);
        }
        if ($relation->kind !== RelationKind::BelongsTo && $related->key !== null) {
            // Of several, Tide shows the first by key.
            $value->orderBy("{$as}.{$related->key->column}")->limit(1);
        }
        return $steps === []
            ? $value->select("{$as}.{$related->columns[$last]->column}")
            : $value->selectSub(self::value($query, $related, $as, $steps, $last, $depth + 1), 'deck_value');
    }
}
