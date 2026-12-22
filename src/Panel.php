<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Database\Field;
use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Show\Mark;
use Crab\Deck\Show\Sign;
use Crab\Deck\Show\Words;
use Crab\Deck\Table\Listed;
use Crab\Deck\Table\Part;
use Crab\Deck\Table\Source;
use Crab\Deck\Table\Table;
use Crab\Tide\Description;
use Crab\Tide\ModelMap;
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
        $entries = $resources = [];
        $of = array_filter($classes, static fn(string $class): bool => is_subclass_of($class, Resource::class));
        $made = array_combine($of, array_map(self::made(...), $of));
        /** @var \ArrayObject<string, string> $services */
        $services = new \ArrayObject();
        foreach ($classes as $class) {
            $entry = match (true) {
                is_subclass_of($class, Resource::class) => null,
                is_subclass_of($class, Page::class) => self::pageOf($class, $container, $services),
                default => throw new \LogicException(
                    "{$class} is neither a resource nor a page of the panel; extend "
                    . Resource::class
                    . ' or '
                    . Page::class
                    . '.',
                ),
            };
            if ($entry === null) {
                $entry = $resources[$class] = self::resourceOf($class, $made, $container, $services);
            }
            if (isset($entries[$entry->name])) {
                throw new \LogicException(
                    "Two parts of the panel are called \"{$entry->name}\", {$class} the second; rename one.",
                );
            }
            $entries[$entry->name] = $entry;
        }
        // Once every table is known, since a row's page may list the rows of any other resource.
        foreach ($resources as $class => $resource) {
            $entries[$resource->name] = self::pagesOf($class, $resource, $resources, $container, $services);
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
     * What this person may see, in the order the application listed it, each group where its first is.
     *
     * @return list<array<string, string>>
     */
    public function menu(Given $given, Access $access): array
    {
        $groups = [];
        foreach ($this->entries as $name => $entry) {
            $resource = $entry instanceof DescribedResource;
            if (!$access->may($given->typed(Person::class), 'see', $resource ? $entry->resource : $entry->page, null)) {
                continue;
            }
            // What stands under no heading is a group of its own, so that it keeps its place.
            $groups[$entry->group ?? " {$name}"][] = array_filter(
                [
                    'label' => $entry->label,
                    'to' => $resource ? "/r/{$name}" : "/p/{$name}",
                    'group' => $entry->group,
                    'badge' => $resource ? $entry->badge($given) : null,
                    'mark' => $entry->mark?->value,
                ],
                static fn(?string $value): bool => $value !== null,
            );
        }
        return array_merge(...array_values($groups));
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
     * The resource with its table.
     *
     * @param class-string<Resource> $class
     * @param array<class-string<Resource>, Resource> $made Every resource of the panel.
     * @param \ArrayObject<string, string> $services
     */
    private static function resourceOf(
        string $class,
        array $made,
        ContainerInterface $container,
        \ArrayObject $services,
    ): DescribedResource {
        $resource = $made[$class];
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
        $label = $resource->label === '' ? Words::label($short) : $resource->label;
        $place = new Place($class, 'table', [Part::class], [Person::class], false, $model, $container, $services);
        $queries = ModelMap::of($model->model)->queryClass;
        $asks = static fn(string $method, array $types): ?Call => (
            method_exists($resource, $method)
                ? $place->in($method . '()')->giving($types)->call([$resource, $method](...), 'its parameters')
                : null
        );
        $source = new Source($model, $model->key, $label, $asks('query', [$queries, Person::class]));
        $listed = new Listed(self::slug($short), $resource, $queries);
        $undone = $resource->table(Table::make($label));
        if (!$undone->hasColumns()) {
            $undone = new FromModel($model, $made)->table($undone);
        }
        return new DescribedResource(
            $listed->name,
            $label,
            Words::label(new \ReflectionClass($model->model)->getShortName()),
            $resource->group === '' ? null : $resource->group,
            self::mark($class, $resource->mark),
            $resource,
            $model,
            $listed,
            $source,
            $undone,
            $undone->of($listed, $source, $place),
            $asks('title', [$model->model, Person::class]) ?? self::title($class, $resource->title, $model),
            $asks('badge', [$queries, Person::class]),
        );
    }

    /**
     * The same resource with a row's page and its form.
     *
     * @param class-string<Resource> $class
     * @param array<class-string<Resource>, DescribedResource> $resources
     * @param \ArrayObject<string, string> $services
     */
    private static function pagesOf(
        string $class,
        DescribedResource $described,
        array $resources,
        ContainerInterface $container,
        \ArrayObject $services,
    ): DescribedResource {
        $model = $described->model;
        $infolist = $described->resource->infolist(new Infolist());
        if ($infolist->isEmpty()) {
            $made = array_map(static fn(DescribedResource $one): Resource => $one->resource, $resources);
            $infolist = new FromModel($model, $made)->infolist($infolist);
        }
        $types = [$model->model, Person::class];
        return $described->with(
            $infolist->prepare(
                new Place(
                    $class,
                    'infolist',
                    Infolist::FAMILIES,
                    $types,
                    false,
                    $model,
                    $container,
                    $services,
                    resources: $resources,
                ),
            ),
            $described
                ->resource
                ->form(new Form())
                ->prepare(
                    new Place($class, 'form', Form::FAMILIES, [Person::class], true, $model, $container, $services),
                ),
        );
    }

    /**
     * @param class-string<Resource> $class
     * @return string|null The property that says what a row is called.
     */
    private static function title(string $class, string $title, Description $model): ?string
    {
        if ($title === '') {
            return FromModel::title($model);
        }
        $column = $model->columns[$title] ?? null;
        if ($column === null || $column->hidden || $column->type !== Field::STRING) {
            throw new \LogicException(
                "{$class} titles its rows by \"{$title}\", which is no text of {$model->model} that may be shown; name one that is, or write title(), which is given the row.",
            );
        }
        return $title;
    }

    private static function mark(string $class, string $mark): Mark|Sign|null
    {
        try {
            return $mark === '' ? null : Mark::named($mark);
        } catch (\LogicException $error) {
            throw new \LogicException("{$class}: {$error->getMessage()}", previous: $error);
        }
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
        return new DescribedPage(
            self::slug($short),
            $page->label === '' ? Words::label($short) : $page->label,
            $page->group === '' ? null : $page->group,
            self::mark($class, $page->mark),
            $page,
            $blocks,
        );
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

    /**
     * What a class is called in addresses: "battle-results".
     *
     * @internal
     */
    public static function slug(string $short): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', $short));
    }
}
