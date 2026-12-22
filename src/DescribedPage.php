<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Show\Mark;
use Crab\Deck\Show\Sign;

/**
 * A page as the panel keeps it: its blocks, checked and ready to draw.
 *
 * @internal
 */
final readonly class DescribedPage
{
    /**
     * @param list<Block> $blocks
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?string $group,
        public Mark|Sign|null $mark,
        public Page $page,
        public array $blocks,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function draw(Given $given): array
    {
        $drawn = [];
        foreach ($this->blocks as $block) {
            $one = $block->draw($given);
            if ($one !== null) {
                $drawn[] = $one;
            }
        }
        return $drawn;
    }
}
