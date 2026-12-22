<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Show\Words;
use Crab\Tide\Description;
use Psr\Container\ContainerInterface;

/**
 * Every resource and page of the application, described and checked once,
 * before anything serves. It is shared by every request and never changes.
 */
final readonly class Panel
{
    /**
     * @param array<string, DescribedResource|DescribedPage> $entries By name, in the order of the menu.
     * @param array<string, string> $services What the container must make for the closures, with where each is asked for.
     */
    private function __construct(
        public string $name,
        private array $entries,
        public array $services,
    ) {}

    /**
     * @param list<class-string<Resource|Page>> $classes
     * @throws \LogicException for a description that cannot be honoured, saying where it is and what is wrong.
     */
    public static function describe(string $name, array $classes, ContainerInterface $container): self
    {
        $entries = [];
        /** @var \ArrayObject<string, string> $services */
        $services = new \ArrayObject();
        foreach ($classes as $class) {
            $entry = match (true) {
                is_subclass_of($class, Resource::class) => self::resourceOf($class, $container, $services),
                is_subclass_of($class, Page::class) => self::pageOf($class, $container, $services),
                default => throw new \LogicException(
                    "{$class} is neither a resource nor a page of the panel; extend "
                    . Resource::class
                    . ' or '
                    . Page::class
                    . '.',
                ),
            };
            if (isset($entries[$entry->name])) {
                throw new \LogicException(
                    "Two parts of the panel are called \"{$entry->name}\", {$class} the second; rename one.",
                );
            }
            $entries[$entry->name] = $entry;
        }
        return new self($name, $entries, $services->getArrayCopy());
    }

    public function resource(string $name): ?DescribedResource
    {
        $entry = $this->entries[$name] ?? null;
        return $entry instanceof DescribedResource ? $entry : null;
    }

    public function page(string $name): ?DescribedPage
    {
        $entry = $this->entries[$name] ?? null;
        return $entry instanceof DescribedPage ? $entry : null;
    }

    /**
     * What this person may see, in the order the application listed it.
     *
     * @return list<array{label: string, to: string}>
     */
    public function menu(Person $person, Access $access): array
    {
        $menu = [];
        foreach ($this->entries as $name => $entry) {
            $on = $entry instanceof DescribedResource ? $entry->resource : $entry->page;
            if ($access->may($person, 'see', $on, null)) {
                $menu[] = [
                    'label' => $entry->label,
                    'to' => match (true) {
                        $entry instanceof DescribedPage => "/p/{$name}",
                        // Until there are lists, a resource with nothing to look at opens at its form.
                        $entry->infolist->isEmpty() && in_array('create', $entry->resource->can, true)
                            => "/r/{$name}/new",
                        default => "/r/{$name}",
                    },
                ];
            }
        }
        return $menu;
    }

    /**
     * One line for each resource and page, for `php cua describe`.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->entries as $name => $entry) {
            $lines[] = $entry instanceof DescribedResource
                ? "resource {$name}: " . $entry->resource::class . " of {$entry->model->model}"
                : "page {$name}: " . $entry->page::class;
        }
        return $lines;
    }

    /**
     * @param class-string<Resource> $class
     * @param \ArrayObject<string, string> $services
     */
    private static function resourceOf(
        string $class,
        ContainerInterface $container,
        \ArrayObject $services,
    ): DescribedResource {
        $resource = self::made($class);
        if (!isset($resource->model)) {
            throw new \LogicException("{$class} has no model; write public string \$model = ...::class;.");
        }
        $model = Description::of($resource->model);
        if ($model->key === null) {
            throw new \LogicException("{$class} is of {$model->model}, which has no key to find a row by.");
        }
        $unknown = array_diff($resource->can, ['create', 'edit', 'delete']);
        if ($unknown !== []) {
            throw new \LogicException(
                "{$class} can \"" . implode('", "', $unknown) . '"; $can takes "create", "edit" and "delete".',
            );
        }
        $short = new \ReflectionClass($class)->getShortName();
        return new DescribedResource(
            self::slug($short),
            Words::label($short),
            Words::label(new \ReflectionClass($model->model)->getShortName()),
            $resource,
            $model,
            $resource
                ->infolist(new Infolist())
                ->prepare(
                    new Place(
                        $class,
                        'infolist',
                        Infolist::FAMILIES,
                        [$model->model, Person::class],
                        false,
                        $model,
                        $container,
                        $services,
                    ),
                ),
            $resource
                ->form(new Form())
                ->prepare(
                    new Place($class, 'form', Form::FAMILIES, [Person::class], true, $model, $container, $services),
                ),
        );
    }

    /**
     * @param class-string<Page> $class
     * @param \ArrayObject<string, string> $services
     */
    private static function pageOf(string $class, ContainerInterface $container, \ArrayObject $services): DescribedPage
    {
        $page = self::made($class);
        $short = new \ReflectionClass($class)->getShortName();
        $place = new Place($class, 'page', [Layout::class], [Person::class], false, null, $container, $services);
        $blocks = [];
        foreach (array_values($page->content()) as $index => $block) {
            $blocks[] = $block->prepare($place->child($index));
        }
        return new DescribedPage(self::slug($short), Words::label($short), $page, $blocks);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function made(string $class): object
    {
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new \LogicException("{$class} cannot be made; list a class that is not abstract.");
        }
        if (($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
            throw new \LogicException(
                "{$class} takes something in its constructor. It is described once for every request; take the service in the closure that needs it.",
            );
        }
        return new $class();
    }

    private static function slug(string $short): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', $short));
    }
}
