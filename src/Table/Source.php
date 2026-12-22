<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Contracts\Database\Field;
use Crab\Deck\Access;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;

/**
 * Which rows a resource has for someone: those of its model that Access and
 * its query() keep, and in a related list those that belong to the row it stands on. Every read of
 * a resource starts here, so a row out of its reach cannot be named.
 *
 * @internal
 */
final readonly class Source
{
    /**
     * @param Resource $resource Whose rows they are, for what Access says of them.
     * @param string $named What query() is called in a message.
     * @param Call|null $query The resource's query().
     * @param class-string<Model>|null $of In a related list, the model it stands on.
     * @param string|null $relation The relation of that model whose rows these are.
     * @param Call|null $further The related list's own query().
     */
    public function __construct(
        public Description $model,
        public DescribedColumn $key,
        private Resource $resource,
        private string $named,
        private ?Call $query,
        private ?string $of = null,
        private ?string $relation = null,
        private ?Call $further = null,
    ) {}

    /**
     * The same rows, of those that belong to one of another model.
     *
     * @param class-string<Model>|null $model Null where only the query says which rows.
     */
    public function of(?string $model, ?string $relation, ?Call $query): self
    {
        return new self(
            $this->model,
            $this->key,
            $this->resource,
            $this->named,
            $this->query,
            $model,
            $relation,
            $query,
        );
    }

    /**
     * A query of these rows. More conditions may follow: those here stand in
     * groups of their own, so that no "or" in one lets the others be passed by.
     */
    public function start(Given $given): ModelQuery
    {
        $query =
            $this->of !== null && $this->relation !== null
                ? $given->typed($this->of)->related($this->relation)
                : $this->model->model::query();
        $access = $given->named('access');
        if (!$access instanceof Access) {
            throw new \LogicException('The rows of a resource were asked for without saying who asks.');
        }
        self::grouped(
            $query,
            fn(ModelQuery $group): mixed => $access->rows($given->typed(Person::class), $this->resource, $group),
            'rows() of ' . $access::class,
        );
        if ($this->query !== null) {
            self::narrow($query, $this->query, $given, "query() of {$this->named}");
        }
        if ($this->further !== null) {
            self::narrow($query, $this->further, $given, "query() of the related {$this->named}");
        }
        return $query;
    }

    /**
     * A key as it stands in an address, as the model holds it; null when it can be none.
     */
    public function key(string $sent): int|string|null
    {
        if ($this->key->type !== Field::INT) {
            return $sent;
        }
        $key = filter_var($sent, FILTER_VALIDATE_INT);
        // " 1" and "+1" are numbers too, but one row has one address.
        return $key === false || (string) $key !== $sent ? null : $key;
    }

    public function keyOf(Model $row): int|string
    {
        return $row->{$this->key->name};
    }

    /**
     * Lets a closure of the application add its conditions, in a group.
     */
    public static function narrow(ModelQuery $query, Call $call, Given $given, string $what): void
    {
        self::grouped($query, static fn(ModelQuery $group): mixed => $call->with($given->with($group)), $what);
    }

    /**
     * @param \Closure(ModelQuery): mixed $add
     */
    private static function grouped(ModelQuery $query, \Closure $add, string $what): void
    {
        $query->where(static function (ModelQuery $group) use ($add, $what): void {
            $answer = $add($group);
            if ($answer instanceof ModelQuery && $answer !== $group) {
                throw new \LogicException(
                    "{$what} gives another query than it was given; add conditions to the one it is given.",
                );
            }
        });
        // An order or a limit of its own would go before the list's, and pages would then lose rows.
        $sql = $query->toSql();
        if (preg_match('/ (order by|limit) [^()]*$/D', $sql) === 1) {
            throw new \LogicException(
                "{$what} puts the rows in order or limits them; it only says which rows there are. Say their order with defaultSort().",
            );
        }
    }
}
