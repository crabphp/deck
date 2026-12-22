<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

/**
 * Text in Markdown, with buttons for the common marks and a look at how it
 * will be. It is kept as it is written: whoever shows it makes the HTML.
 */
class MarkdownEditor extends Written
{
    public function is(): string
    {
        return 'markdown';
    }
}
