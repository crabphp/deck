<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Container\Container;
use Crab\Contracts\Definition;
use Crab\Deck\Session\OpenAccess;

/**
 * Describes the panel once every plugin and the application's setup have
 * run, so that a mistake in it stops the server from starting.
 *
 * @internal
 */
final class PanelDefinition implements Definition
{
    private ?Panel $panel = null;

    /**
     * @param list<class-string<Resource|Page>> $classes
     */
    public function __construct(
        private readonly array $classes,
        private readonly Container $container,
    ) {}

    public function name(): string
    {
        return 'deck';
    }

    public function finish(): void
    {
        $config = $this->container->get(Config::class);
        if (!$this->container->has(Access::class)) {
            if (filter_var($config->get('app.debug'), FILTER_VALIDATE_BOOL) !== true) {
                throw new \LogicException(
                    'Deck does not know who may use the panel: bind '
                    . Access::class
                    . ' to a class of yours in the application\'s setup. Without one it starts only with app.debug on, for this machine alone.',
                );
            }
            $this->container->instance(Access::class, new OpenAccess());
        }
        $name = $config->get('deck.name') ?? $config->get('app.name');
        $this->panel = Panel::describe((string) $name, $this->classes, $this->container);
        $this->container->instance(Panel::class, $this->panel);
    }

    public function entries(): array
    {
        return $this->panel->services ?? [];
    }

    public function describe(): array
    {
        return $this->panel?->lines() ?? [];
    }
}
