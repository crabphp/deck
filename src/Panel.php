<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Database\Field;
use Crab\Deck\Action\Act;
use Crab\Deck\Form\Form;
use Crab\Deck\Form\State;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Show\Words;
use Crab\Deck\Table\Filter;
use Crab\Deck\Table\Filters;
use Crab\Deck\Table\Listed;
use Crab\Deck\Table\Part;
use Crab\Deck\Table\Source;
use Crab\Deck\Table\Table;
use Crab\Tide\Description;
use Crab\Tide\ModelQuery;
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
                is_subclass_of($class, Page::class) => self::pageOf($class),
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
        foreach ($entries as $entry) {
            if (!$entry instanceof DescribedPage) {
                continue;
            }

            $entries[$entry->name] = self::filled($entry, $resources, $container, $services);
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
            if ($resource && !$entry->resource->menu) {
                continue;
            }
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
                    'mark' => $entry->mark,
                    'new' => $resource && $entry->makes($given, $access) ? 'New ' . mb_strtolower($entry->one) : null,
                ],
                static fn(?string $value): bool => $value !== null,
            );
        }
        return array_merge(...array_values($groups));
    }

    /**
     * The resources whose rows are looked for by the search over everything, of those this person may see.
     *
     * @return list<DescribedResource>
     */
    public function searched(Given $given, Access $access): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn(DescribedResource|DescribedPage $entry): bool => (
                $entry instanceof DescribedResource
                && $entry->resource->menu
                && $entry->resource->inSearch
                && $access->may($given->typed(Person::class), 'see', $entry->resource, null)
            ),
        ));
    }

    /**
     * The icons of the screens this person may see, by their names.
     *
     * @return array<string, true>
     */
    public function icons(Given $given, Access $access): array
    {
        $icons = [];
        foreach ($this->entries as $entry) {
            $on = $entry instanceof DescribedResource ? $entry->resource : $entry->page;
            if ($access->may($given->typed(Person::class), 'see', $on, null)) {
                $icons = [...$icons, ...$entry->icons->getArrayCopy()];
            }
        }
        return $icons;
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
        $queries = $model->query;
        $asks = static fn(string $method, array $types, array $names = []): ?Call => (
            method_exists($resource, $method)
                ? $place->in($method . '()')->giving($types)->call([$resource, $method](...), 'its parameters', $names)
                : null
        );
        self::checkMethods($resource);
        $source = new Source($model, $model->key, $resource, $label, $asks('query', [$queries, Person::class]));
        $one = $resource->one === ''
            ? Words::label(new \ReflectionClass($model->model)->getShortName())
            : $resource->one;
        $listed = new Listed(
            self::slug($short),
            $resource,
            $model,
            $label,
            $one,
            $asks('title', [$model->model, Person::class]) ?? self::title($class, $resource->title, $model),
            $asks('saving', [State::class, Person::class], ['values']),
        );
        $undone = $resource->table(Table::make($label));
        if (!$undone->hasColumns()) {
            $undone = new FromModel($model, $made)->table($undone);
        }
        return new DescribedResource(
            $listed->name,
            $label,
            $one,
            $resource->group === '' ? null : $resource->group,
            self::mark($class, $resource->mark, $place),
            $resource,
            $model,
            $listed,
            $source,
            $undone,
            $undone->of($listed, $source, $place),
            $asks('badge', [$queries, Person::class]),
            $place->icons,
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
                    listed: $described->listed,
                    icons: $described->icons,
                ),
            ),
            self::formOf($described)
                ->prepare(
                    new Place(
                        $class,
                        'form',
                        Form::FAMILIES,
                        [Person::class],
                        true,
                        $model,
                        $container,
                        $services,
                        icons: $described->icons,
                    ),
                ),
        );
    }

    /**
     * The form a resource says, or one made from the model when it says that its rows can be filled in and not how.
     */
    private static function formOf(DescribedResource $described): Form
    {
        $form = $described->resource->form(new Form());
        $can = array_intersect(['create', 'edit'], $described->resource->can);
        return $form->isEmpty() && $can !== [] ? new FromModel($described->model)->form($form) : $form;
    }

    /**
     * Refuses a method that was meant to be one Deck reads: written otherwise, not public, or answering something else.
     */
    private static function checkMethods(Resource|Page $resource): void
    {
        $reflection = new \ReflectionClass($resource);
        $known = $resource instanceof Page
            ? ['content', 'filters', 'actions']
            : ['query', 'title', 'badge', 'saving', 'table', 'form', 'infolist'];
        foreach ($reflection->getMethods() as $method) {
            $name = $method->getName();
            if (
                in_array($method->getDeclaringClass()->getName(), [Resource::class, Page::class], true)
                || str_starts_with($name, '__')
            ) {
                continue;
            }
            if (!in_array($name, $known, true)) {
                $meant = array_find($known, static fn(string $one): bool => self::isClose($name, $one));
                if ($meant !== null && $method->isPublic()) {
                    throw new \LogicException(
                        "{$reflection->getName()}::{$name}() is read by nobody; did you mean {$meant}()? If it is a method of your own, name it less alike, or make it private.",
                    );
                }
                continue;
            }
            if (!$method->isPublic()) {
                throw new \LogicException("{$reflection->getName()}::{$name}() is read by Deck; make it public.");
            }
            $gives = match ($name) {
                'query' => [ModelQuery::class, 'static', 'self'],
                'title' => ['string', 'null'],
                'badge' => ['int', 'string', 'null'],
                'saving' => ['array'],
                default => null,
            };
            $type = $method->getReturnType();
            foreach ($gives === null || $type === null ? [] : self::typesOf($type) as $one) {
                if (!in_array($one, $gives, true) && !is_a($one, ModelQuery::class, true)) {
                    throw new \LogicException(
                        "{$reflection->getName()}::{$name}() gives {$type}, and Deck reads "
                        . ($name === 'query' ? 'the query it was given' : implode(' or ', array_diff($gives, ['null'])))
                        . ' from it.',
                    );
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function typesOf(\ReflectionType $type): array
    {
        $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];
        $names = array_map(static fn(\ReflectionType $one): string => ltrim((string) $one, '?'), $types);
        return $type->allowsNull() ? array_values(array_unique([...$names, 'null'])) : $names;
    }

    /**
     * Whether one name is likely the other misspelt: another case, a letter or two too many, too few or wrong, or two
     * that changed places.
     */
    private static function isClose(string $name, string $known): bool
    {
        $name = strtolower($name);
        $sorted = static function (string $text): string {
            $letters = str_split($text);
            sort($letters);
            return implode('', $letters);
        };
        return (
            levenshtein($name, $known) <= (strlen($known) > 5 ? 2 : 1)
            || strlen($name) === strlen($known)
            && $sorted($name) === $sorted($known)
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

    private static function mark(string $class, string $mark, Place $place): ?string
    {
        try {
            return $mark === '' ? null : $place->icon($mark);
        } catch (\LogicException $error) {
            throw new \LogicException("{$class}: {$error->getMessage()}", previous: $error);
        }
    }

    /**
     * @param class-string<Page> $class
     */
    private static function pageOf(string $class): DescribedPage
    {
        $page = self::made($class);
        $short = new \ReflectionClass($class)->getShortName();
        self::checkMethods($page);
        return new DescribedPage(
            self::slug($short),
            $page->label === '' ? Words::label($short) : $page->label,
            $page->group === '' ? null : $page->group,
            $page,
        );
    }

    /**
     * The same page with what is on it.
     *
     * @param array<class-string<Resource>, DescribedResource> $resources
     * @param \ArrayObject<string, string> $services
     */
    private static function filled(
        DescribedPage $described,
        array $resources,
        ContainerInterface $container,
        \ArrayObject $services,
    ): DescribedPage {
        $page = $described->page;
        $place = new Place(
            $page::class,
            'page',
            Infolist::FAMILIES,
            [Person::class],
            false,
            null,
            $container,
            $services,
            resources: $resources,
            page: $page,
            icons: $described->icons,
        );
        $mark = self::mark($page::class, $page->mark, $place);
        foreach (['filters' => Filter::class, 'actions' => Act::class, 'content' => Block::class] as $method => $kind) {
            foreach ($page->{$method}() as $one) {
                if (!$one instanceof $kind) {
                    throw $place->mistake("{$method}() gives a " . get_debug_type($one) . " among its {$kind}.");
                }
            }
        }
        $filters = Filters::prepare($page->filters(), $place->in('page, filters()')->narrowing([Person::class]));
        // Given everywhere on a page, though it has none: one that asks for them is then told what it lacks by name.
        $place = $place->narrowedBy($filters->names());
        $blocks = [];
        foreach (array_values($page->content()) as $index => $block) {
            $blocks[] = $block->prepare($place->child($index));
        }
        $actions = Table::prepared(array_values($page->actions()), $place->pageActions());
        Infolist::checkNames($blocks, $actions, $place);
        return $described->with($blocks, $filters, $actions, $mark);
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
