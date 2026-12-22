<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\State;

/**
 * One thing on a page: a section, a value, a field. It is described once a
 * worker and draws every request, so it is immutable: each method gives a
 * changed copy, and what belongs to a request is an argument.
 *
 * An option holds a value or a closure. prepare() turns the closures into
 * Calls when the server starts, which is when a mistake in one is found.
 */
abstract class Block
{
    /**
     * The options asked again at each change of a form, and so given its State.
     */
    private const array AGAIN = ['visible', 'required', 'options', 'live'];

    /**
     * @var array<string, mixed>
     */
    private array $options = [];

    /**
     * Which block this is on its page; empty until prepared.
     */
    private string $id = '';

    public function id(): string
    {
        return $this->id;
    }

    /**
     * What it is called in the protocol: "section".
     */
    abstract public function is(): string;

    /**
     * Whether it is shown: always, never, or as a closure says.
     */
    public function visible(bool|\Closure $visible = true): static
    {
        return $this->with('visible', $visible);
    }

    /**
     * The same block, checked against where it stands, with its closures
     * ready to be called.
     *
     * @throws \LogicException for a description that cannot be drawn.
     */
    public function prepare(Place $place): static
    {
        $allowed = array_filter($place->families, fn(string $family): bool => $this instanceof $family);
        if ($allowed === []) {
            throw $place->mistake($this->named() . ' cannot stand here; ' . $this->belongs());
        }
        $copy = clone $this;
        $copy->id = $place->id;
        foreach ($this->options as $option => $value) {
            if (!$value instanceof \Closure) {
                continue;
            }
            $copy->options[$option] = $this->call($option, $value, $place);
        }
        return $copy;
    }

    /**
     * The block as the browser is sent it, or null when it is not to be shown.
     *
     * @return array<string, mixed>|null
     */
    abstract public function draw(Given $given): ?array;

    /**
     * The block in a message: 'Text "plan"'.
     */
    public function named(): string
    {
        return new \ReflectionClass($this)->getShortName();
    }

    /**
     * Where a block of this family may stand, for the message that refuses it elsewhere.
     */
    abstract protected function belongs(): string;

    /**
     * The values its closures are given by name.
     *
     * @return list<string>
     */
    protected function names(): array
    {
        return [];
    }

    /**
     * An option's closure, ready to be called. One that is given something
     * else than the rest says so here.
     */
    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        return $place->call(
            $closure,
            "{$option}() of {$this->named()}",
            [...$place->names, ...$this->names()],
            in_array($option, self::AGAIN, true),
        );
    }

    protected function with(string $option, mixed $value): static
    {
        $copy = clone $this;
        $copy->options[$option] = $value;
        return $copy;
    }

    /**
     * An option as it was given: a value, or the Call its closure became.
     */
    protected function option(string $option, mixed $default = null): mixed
    {
        return $this->options[$option] ?? $default;
    }

    /**
     * An option's value for this request.
     */
    protected function value(string $option, Given $given, mixed $default = null): mixed
    {
        $value = $this->options[$option] ?? $default;
        return $value instanceof Call ? $value->with($given) : $value;
    }

    /**
     * Whether it comes and goes as the form it is in is filled in. Such a
     * block is always sent, with its id, and the form's state says when it is hidden.
     */
    public function conditional(): bool
    {
        $visible = $this->option('visible');
        return $visible instanceof Call && $visible->takes(State::class);
    }

    /**
     * Whether it is on this person's page at all.
     */
    public function present(Given $given): bool
    {
        return $this->conditional() || $this->shown($given);
    }

    public function shown(Given $given): bool
    {
        return (bool) $this->value('visible', $given, true);
    }

    /**
     * Only what is said: an option left alone is left out.
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    protected static function said(array $block): array
    {
        return array_filter($block, static fn(mixed $value): bool => $value !== null && $value !== false);
    }
}
