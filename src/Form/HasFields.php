<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

/**
 * An error that is about fields of a form.
 *
 * @internal
 */
interface HasFields extends \Throwable
{
    /**
     * What is wrong, in whole sentences, by the field's name, or "releases.0.sha1" for one in a repeater.
     *
     * @return array<string, list<string>>
     */
    public function fields(): array;
}
