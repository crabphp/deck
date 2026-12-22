<?php

declare(strict_types=1);

namespace Crab\Deck;

/**
 * Dispatched after something was done in the panel, for an application that
 * keeps a log of who did what:
 *
 *     $events->listen(Changed::class, WriteLog::class);
 *
 * One is dispatched for each row, once its change is there for good. What a
 * listener throws is logged and changes nothing of the answer, as what was
 * done is done.
 */
final readonly class Changed
{
    /**
     * @param Person $person Who did it.
     * @param string $did What: "create", "edit", "delete", or an action's name.
     * @param class-string<Resource|Page> $resource Whose row it is, or the page it was done on that is about none.
     * @param int|string|null $key Which row; null for what was done to none.
     * @param string $title What the row was called.
     * @param array<string, mixed> $values What was filled in, by field: of an edit, what was changed. What is #[Hidden]
     *     in the model is left out, and a file is its name.
     */
    public function __construct(
        public Person $person,
        public string $did,
        public string $resource,
        public int|string|null $key,
        public string $title,
        public array $values = [],
    ) {}
}
