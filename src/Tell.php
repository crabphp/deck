<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Events\Dispatcher;
use Crab\Contracts\Log\Logger;
use Crab\Deck\Table\Listed;
use Crab\Tide\Model;
use Psr\Container\ContainerInterface;

/**
 * Tells the application what was done, and its log what went wrong.
 *
 * @internal
 */
final readonly class Tell
{
    public function __construct(
        private ContainerInterface $container,
    ) {}

    /**
     * @param array<string, mixed> $values
     */
    public function changed(Given $given, string $did, Listed $listed, ?Model $row, array $values): void
    {
        $this->say(
            new Changed(
                $given->typed(Person::class),
                $did,
                $listed->resource::class,
                $row === null ? null : $listed->keyOf($row),
                $row === null ? '' : $listed->titleOf($row, $given),
                $values,
            ),
        );
    }

    public function say(Changed $changed): void
    {
        if (!$this->container->has(Dispatcher::class)) {
            return;
        }
        try {
            $this->container->get(Dispatcher::class)->dispatch($changed);
        } catch (\Throwable $error) {
            $this->failed("Telling of \"{$changed->did}\" in the panel failed", $error);
        }
    }

    public function failed(string $what, \Throwable $error): void
    {
        if ($this->container->has(Logger::class)) {
            $this->container->get(Logger::class)->error("{$what}: {message}", [
                'message' => $error->getMessage(),
                'exception' => $error,
            ]);
        }
    }
}
