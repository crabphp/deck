<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Tide\Model;
use Crab\Tide\ModelQuery;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\MessageInterface;

/**
 * A closure of the application, or a class of it with handle(), and where
 * each of its arguments comes from: a value given by name, an object given
 * by its type, such as the row or the person, or a service of the container.
 *
 * The signature is read once, when the server starts, and an argument that
 * could never be given is refused then. A Call is kept for the worker's life
 * and shared by every request, so it holds the plan and never a value. The
 * closure is shared too: what it keeps from one call, in a `static` or in
 * what it takes by reference, would be there for the next person. Those are
 * refused as well. A class with handle() is made once a worker, like any
 * service, and must keep nothing of a call either.
 */
final readonly class Call
{
    private const string NAMED = 'named';
    private const string TYPED = 'typed';
    private const string SERVICE = 'service';
    private const string FIXED = 'fixed';

    /**
     * @param list<array{string, mixed}> $plan Where each argument comes from, and its name, type or default.
     */
    private function __construct(
        private \Closure|string $do,
        private array $plan,
        private ContainerInterface $container,
    ) {}

    /**
     * @param \Closure|string $do A closure, or the name of a class with handle().
     * @param list<string> $names The values it will be given by name.
     * @param list<class-string> $types The objects it will be given by type.
     * @param string $where Where it stands, for the message: "Demo\Admin\News, form, visible() of "published_at"".
     * @throws \LogicException naming the parameter that cannot be given.
     */
    public static function prepare(
        \Closure|string $do,
        array $names,
        array $types,
        ContainerInterface $container,
        string $where,
    ): self {
        if ($do instanceof \Closure) {
            $function = new \ReflectionFunction($do);
            self::mustKeepNothing($function, $where);
        } elseif (class_exists($do) && method_exists($do, 'handle')) {
            $function = new \ReflectionMethod($do, 'handle');
        } else {
            throw new \LogicException("{$where} names {$do}; give a closure, or a class with a handle() method.");
        }
        $plan = [];
        foreach ($function->getParameters() as $parameter) {
            if ($parameter->isVariadic()) {
                break;
            }
            $plan[] = self::source($parameter, $names, $types, $container) ?? throw new \LogicException(
                "{$where} takes \${$parameter->getName()}"
                . ($parameter->hasType() ? ", a {$parameter->getType()}" : ', which has no type')
                . ', which cannot be given. '
                . self::offered($names, $types)
                . ' Anything else must be a service the container can make.',
            );
        }
        return new self($do, $plan, $container);
    }

    /**
     * @throws \LogicException for a closure that has a place to keep something for its next call.
     */
    private static function mustKeepNothing(\ReflectionFunction $closure, string $where): void
    {
        $used = $closure->getClosureUsedVariables();
        // Of a method, as in $this->canSee(...), the statics are the method's own and no less shared.
        $statics = array_keys(array_diff_key($closure->getStaticVariables(), $used));
        $shared = array_filter(
            array_keys($used),
            static fn(string $name): bool => \ReflectionReference::fromArrayElement($used, $name) !== null,
        );
        $name = [...$statics, ...array_values($shared)][0] ?? null;
        if ($name !== null) {
            throw new \LogicException(
                "{$where} keeps \${$name} from one call to the next, "
                . ($statics === [] ? 'by reference' : 'as a static')
                . ', and one closure answers everyone. Work it out each time, or ask a service for it.',
            );
        }
    }

    /**
     * Whether any argument is an object of this class, given for the call.
     */
    public function takes(string $class): bool
    {
        return in_array([self::TYPED, $class], $this->plan, true);
    }

    /**
     * Whether any argument is the value of this name.
     */
    public function asks(string $name): bool
    {
        return in_array([self::NAMED, $name], $this->plan, true);
    }

    /**
     * What the container must be able to make for this call: the class with
     * handle() and the services among the arguments.
     *
     * @return list<string>
     */
    public function services(): array
    {
        $services = is_string($this->do) ? [$this->do] : [];
        foreach ($this->plan as [$from, $what]) {
            if ($from !== self::SERVICE) {
                continue;
            }
            $services[] = (string) $what;
        }
        return $services;
    }

    public function with(Given $given): mixed
    {
        $arguments = [];
        foreach ($this->plan as [$from, $what]) {
            $arguments[] = match ($from) {
                self::NAMED => $given->named((string) $what),
                self::TYPED => $given->typed((string) $what),
                self::SERVICE => $this->container->get((string) $what),
                default => $what,
            };
        }
        if ($this->do instanceof \Closure) {
            return ($this->do)(...$arguments);
        }
        return $this->container->get($this->do)->handle(...$arguments);
    }

    /**
     * @param list<string> $names
     * @param list<class-string> $types
     * @return array{string, mixed}|null
     */
    private static function source(
        \ReflectionParameter $parameter,
        array $names,
        array $types,
        ContainerInterface $container,
    ): ?array {
        $classes = self::classes($parameter);
        // By type first: a parameter called $value but typed as the row wants the row.
        foreach ($classes as $class) {
            foreach ($types as $type) {
                if (is_a($type, $class, true)) {
                    return [self::TYPED, $type];
                }
            }
        }
        if (in_array($parameter->getName(), $names, true)) {
            return [self::NAMED, $parameter->getName()];
        }
        foreach ($classes as $class) {
            if (!self::ofARequest($class) && $container->has($class)) {
                return [self::SERVICE, $class];
            }
        }
        return $parameter->isDefaultValueAvailable() ? [self::FIXED, $parameter->getDefaultValue()] : null;
    }

    /**
     * @return list<string>
     */
    private static function classes(\ReflectionParameter $parameter): array
    {
        $type = $parameter->getType();
        $classes = [];
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $one) {
            if (!$one instanceof \ReflectionNamedType || $one->isBuiltin()) {
                continue;
            }
            $classes[] = $one->getName();
        }
        return $classes;
    }

    /**
     * What belongs to one request, or to the moment. The container would make
     * an empty one of each when asked, and keep it for every later request.
     */
    private static function ofARequest(string $class): bool
    {
        foreach ([
            Model::class,
            ModelQuery::class,
            Person::class,
            Form\State::class,
            \Crab\Validation\Data::class,
            MessageInterface::class,
            \DateTimeInterface::class,
        ] as $never) {
            if (is_a($class, $never, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<string> $names
     * @param list<class-string> $types
     */
    private static function offered(array $names, array $types): string
    {
        $given = [...array_map(static fn(string $name): string => '$' . $name, $names), ...$types];
        return $given === [] ? 'Nothing is given here.' : 'Given here: ' . implode(', ', $given) . '.';
    }
}
