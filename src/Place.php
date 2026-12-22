<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\State;
use Crab\Tide\Description;
use Psr\Container\ContainerInterface;

/**
 * Where a block stands, as it is prepared when the server starts: in which
 * resource, in what, and so what its closures can be given. It is where a
 * mistake in a description gets the words to say what and where it is.
 */
final readonly class Place
{
    /**
     * @param string $of The resource or page: "Demo\Admin\News".
     * @param string $in "form", "infolist" or "page".
     * @param list<class-string<Block>> $families The kinds of block that may stand here.
     * @param list<class-string> $types The objects closures are given here.
     * @param bool $live Whether what is here changes as someone fills it in, as a form does. The options that are
     *     asked again at each change are then given the State too, and the others are not, as they would show an old one.
     * @param \ArrayObject<string, string> $services What the container must make, with where it is asked for.
     * @param string $id Which block of its parent this is, and that of its parent: "0.2".
     */
    public function __construct(
        public string $of,
        public string $in,
        public array $families,
        public array $types,
        public bool $live,
        public ?Description $model,
        public ContainerInterface $container,
        public \ArrayObject $services,
        public string $id = '',
    ) {}

    public function child(int $index): self
    {
        return new self(
            $this->of,
            $this->in,
            $this->families,
            $this->types,
            $this->live,
            $this->model,
            $this->container,
            $this->services,
            $this->id === '' ? (string) $index : "{$this->id}.{$index}",
        );
    }

    /**
     * @param string $what The option it was given to: 'visible() of "plan"'.
     * @param list<string> $names
     * @param bool $again Whether it is asked again as a form changes.
     */
    public function call(\Closure|string $do, string $what, array $names = [], bool $again = false): Call
    {
        $where = "{$this->of}, {$this->in}, {$what}";
        $types = $this->live && $again ? [...$this->types, State::class] : $this->types;
        $call = Call::prepare($do, $names, $types, $this->container, $where);
        foreach ($call->services() as $service) {
            $this->services[$service] ??= $where;
        }
        return $call;
    }

    /**
     * A mistake in the description, said with where it is.
     */
    public function mistake(string $message): \LogicException
    {
        return new \LogicException("{$this->of}, {$this->in}: {$message}");
    }
}
