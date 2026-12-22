<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\State;
use Crab\Deck\Table\Filter;
use Crab\Tide\Description;
use Crab\Tide\ModelQuery;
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
     * @param string $in "form", "infolist", "table" or "page".
     * @param list<class-string> $families The kinds of block that may stand here.
     * @param list<class-string> $types The objects closures are given here.
     * @param bool $live Whether what is here changes as someone fills it in, as a form does. The options that are
     *     asked again at each change are then given the State too, and the others are not, as they would show an old one.
     * @param Description|null $model What a row is here; null where there is none, or where PHP makes the rows.
     * @param \ArrayObject<string, string> $services What the container must make, with where it is asked for.
     * @param string $id Which block of its parent this is, and that of its parent: "0.2".
     * @param array<class-string<Resource>, DescribedResource> $resources Those of the panel, for the related lists.
     * @param list<string> $names The values closures are given by name here, beside those of their block.
     * @param list<class-string>|null $once In a table, what is given to what is said once for all its rows, such as a
     *     column's label; null anywhere else.
     * @param class-string<ModelQuery>|null $query In a table of a model, the class of its queries.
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
        public array $resources = [],
        public array $names = [],
        public ?array $once = null,
        public ?string $query = null,
    ) {}

    public function child(int $index): self
    {
        return $this->but(['id' => $this->id === '' ? (string) $index : "{$this->id}.{$index}"]);
    }

    /**
     * Where the columns of a table are that stands here.
     *
     * @param Description|null $model What its rows are; null when PHP makes them, and closures are given each as $row.
     * @param class-string<ModelQuery>|null $query
     */
    public function columns(?Description $model, ?string $query): self
    {
        return $this->but([
            'families' => [Show\Show::class],
            'types' => $model === null ? $this->types : [$model->model, ...$this->types],
            'once' => $this->types,
            'model' => $model,
            'query' => $query,
            'names' => $model === null ? ['row'] : [],
        ]);
    }

    /**
     * Where its filters are, which know no row.
     */
    public function filters(): self
    {
        return $this->but(['families' => [Filter::class], 'types' => $this->once ?? [], 'names' => []]);
    }

    /**
     * The same place, where closures are given these.
     *
     * @param list<class-string> $types
     * @param list<string> $names
     */
    public function giving(array $types, array $names = []): self
    {
        return $this->but(['types' => $types, 'names' => $names, 'live' => false]);
    }

    /**
     * The same, called something else in a message.
     */
    public function in(string $in): self
    {
        return $this->but(['in' => $in]);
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

    /**
     * @param array<string, mixed> $changes
     */
    private function but(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
