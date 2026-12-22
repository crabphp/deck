<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Query;
use Crab\Tide\Description;
use Crab\Tide\HasOne;
use Crab\Tide\ModelMap;
use Crab\Tide\ModelQuery;
use Crab\Tide\MorphOne;

/**
 * The value at the end of a path such as "player.name", as the database
 * finds it: a query inside another, so that rows can be searched and put in
 * order by what another table holds without joining it.
 *
 * It reads the relations' keys from Tide's own map, which its Description
 * does not tell. This is the one place that does.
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
    public static function in(ModelQuery $query, string $path): string|Query
    {
        $steps = explode('.', $path);
        $last = (string) array_pop($steps);
        return $steps === []
            ? $query->qualifier . '.' . $query->map->fields[$last]->column
            : self::value($query, $query->map, $query->qualifier, $steps, $last, 1);
    }

    /**
     * The column of the model that holds the key of the one it belongs to.
     */
    public static function foreignKey(ModelQuery $query, string $relation): string
    {
        return $query->map->relation($relation)->keys($query->map)[1]->column;
    }

    /**
     * @param non-empty-list<string> $steps
     */
    private static function value(
        ModelQuery $query,
        ModelMap $map,
        string $of,
        array $steps,
        string $last,
        int $depth,
    ): Query {
        $relation = $map->relation(array_shift($steps));
        [$related, $local, $foreign] = $relation->keys($map);
        $as = "deck_{$depth}";
        $value = $query->connection->table($related->table, $as)->whereColumn(
            "{$as}.{$foreign->column}",
            '=',
            "{$of}.{$local->column}",
        );
        $morph = $relation->morphType($map);
        if ($morph !== null) {
            $value->where("{$as}.{$morph[0]}", $morph[1]);
        }
        if ($relation->attribute instanceof HasOne || $relation->attribute instanceof MorphOne) {
            // Of several, Tide shows the first by key.
            $value->orderBy("{$as}.{$related->requireKey()->column}")->limit(1);
        }
        return $steps === []
            ? $value->select("{$as}.{$related->fields[$last]->column}")
            : $value->selectSub(self::value($query, $related, $as, $steps, $last, $depth + 1), 'deck_value');
    }
}
