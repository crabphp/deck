<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Resource;
use Crab\Tide\ModelQuery;

/**
 * Whose rows a table has: the resource, what it is called in addresses, and the class of its queries.
 *
 * @internal
 */
final readonly class Listed
{
    /**
     * @param class-string<ModelQuery> $query
     */
    public function __construct(
        public string $name,
        public Resource $resource,
        public string $query,
    ) {}
}
