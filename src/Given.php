<?php

declare(strict_types=1);

namespace Crab\Deck;

/**
 * What one request gives to the closures it runs: values by name, and
 * objects by type. It is made for the request and passed along as an
 * argument, never kept, since the same blocks draw other requests meanwhile.
 */
final readonly class Given
{
    /**
     * @var array<class-string, object>
     */
    private array $typed;

    /**
     * @param array<string, mixed> $named
     */
    public function __construct(
        private array $named = [],
        object ...$typed,
    ) {
        $byClass = [];
        foreach ($typed as $object) {
            $byClass[$object::class] = $object;
        }
        $this->typed = $byClass;
    }

    /**
     * What is given for this person, before there is a row or a form.
     */
    public static function to(Person $person, Access $access): self
    {
        // By name, since what is given by type is given by its own class. No closure is offered it.
        return new self(['access' => $access], $person);
    }

    /**
     * The same, with one more value by name.
     */
    public function and(string $name, mixed $value): self
    {
        return new self([...$this->named, $name => $value], ...array_values($this->typed));
    }

    /**
     * The same, with one more object by its type, in place of another of its class.
     */
    public function with(object $object): self
    {
        return new self($this->named, ...[...array_values($this->typed), $object]);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->named);
    }

    /**
     * Whether an object of this class is given here.
     */
    public function hasTyped(string $class): bool
    {
        return isset($this->typed[$class]);
    }

    public function named(string $name): mixed
    {
        if (!array_key_exists($name, $this->named)) {
            throw new \LogicException("No value \"{$name}\" was given for this call.");
        }
        return $this->named[$name];
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function typed(string $class): object
    {
        return $this->typed[$class] ?? throw new \LogicException("No {$class} was given for this call.");
    }
}
