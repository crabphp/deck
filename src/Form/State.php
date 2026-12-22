<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

/**
 * What a form holds as someone fills it in, given to the closures of its
 * fields. Its fields are read as properties: $state->title.
 *
 * It belongs to one request, which made it from what the browser sent.
 */
final class State
{
    /**
     * @var array<string, true>
     */
    private array $set = [];

    /**
     * @param array<string, mixed> $values Every field of the form, as PHP holds it.
     * @param list<string> $byHand The fields the person has written in or chosen themselves.
     */
    public function __construct(
        private array $values,
        private readonly array $byHand = [],
        private readonly bool $new = true,
    ) {}

    public function __get(string $name): mixed
    {
        $this->check($name);
        return $this->values[$name];
    }

    public function __isset(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function __set(string $name, mixed $value): void
    {
        throw new \LogicException("Write \$state->set('{$name}', ...) to change a field of the form.");
    }

    /**
     * Changes a field, in the browser too.
     */
    public function set(string $name, mixed $value): void
    {
        $this->check($name);
        $this->values[$name] = $value;
        $this->set[$name] = true;
    }

    /**
     * Whether the form is for a new row, and not to change one.
     */
    public function isNew(): bool
    {
        return $this->new;
    }

    /**
     * Whether the person changed this field themselves, so that what was
     * only suggested for it can leave it alone.
     */
    public function byHand(string $name): bool
    {
        $this->check($name);
        return in_array($name, $this->byHand, true);
    }

    /**
     * The fields set() changed.
     *
     * @internal
     * @return list<string>
     */
    public function changes(): array
    {
        return array_keys($this->set);
    }

    /**
     * The same form if one field held something else.
     *
     * @internal
     */
    public function if(string $name, mixed $value): self
    {
        $this->check($name);
        return new self([...$this->values, $name => $value], $this->byHand, $this->new);
    }

    private function check(string $name): void
    {
        if (!array_key_exists($name, $this->values)) {
            throw new \LogicException(
                "This form has no field \"{$name}\"; it has "
                . (implode(', ', array_keys($this->values)) ?: 'none')
                . '.',
            );
        }
    }
}
