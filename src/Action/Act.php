<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Access;
use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Color;
use Crab\Deck\Form\Form;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Show\Mark;
use Crab\Deck\Show\Sign;
use Crab\Deck\Show\Words;
use Crab\Tide\Model;

/**
 * Something that can be done, or somewhere to go, from where it is put: a
 * row of a table, several rows, a table's head, or a row's page. The same
 * one may be put in several of them.
 *
 * Its closures are given what there is where it stands: the row, on a row
 * and on its page, and the person and any service everywhere. One that asks
 * for a row in a table's head is refused when the server starts.
 */
abstract class Act extends Block
{
    /**
     * A row of a table, several that are chosen, the table's head, and the page of one row.
     */
    public const string ROW = 'row';
    public const string BULK = 'bulk';
    public const string HEADER = 'header';
    public const string PAGE = 'page';

    private const array COLORS = [Color::Red, Color::Gray, Color::Amber];

    /**
     * What is said once for all the rows it stands on.
     */
    private const array ONCE = ['label'];

    protected string $at = '';

    /**
     * The class of the rows it is for; null in a table's head.
     *
     * @var class-string<Model>|null
     */
    protected ?string $model = null;

    /**
     * @param string $name What Access::may() is asked for, and what the browser calls it.
     */
    final public function __construct(
        public readonly string $name,
    ) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function is(): string
    {
        return 'act';
    }

    public function label(string|\Closure $label): static
    {
        return $this->with('label', $label);
    }

    public function mark(Mark|Sign|string $mark): static
    {
        return $this->with('mark', Mark::named($mark));
    }

    /**
     * Red for what cannot be undone, amber for what matters, gray for what is seldom wanted.
     */
    public function color(Color|string $color): static
    {
        return $this->with('color', Color::named($color));
    }

    public function danger(): static
    {
        return $this->color(Color::Red);
    }

    /**
     * Shows the mark alone, with the label for whoever points at it or cannot see it.
     */
    public function quiet(bool $quiet = true): static
    {
        return $this->with('quiet', $quiet);
    }

    /**
     * Whether it can be used now. One that cannot is shown all the same; visible() leaves it out.
     */
    public function enabled(bool|\Closure $enabled): static
    {
        return $this->with('enabled', $enabled);
    }

    public function named(): string
    {
        return parent::named() . " \"{$this->name}\"";
    }

    public function prepare(Place $place): static
    {
        $copy = clone $this;
        $copy->at = $place->at ?? throw $place->mistake("{$this->named()} cannot stand here; {$this->belongs()}");
        $copy->model = $place->at === self::HEADER ? null : $place->model?->model;
        $copy = $copy->prepared($place);
        $color = $this->option('color');
        if ($color !== null && !in_array($color, self::COLORS, true)) {
            throw $place->mistake("{$this->named()} is {$color->value}; an action is red, gray or amber.");
        }
        if ($this->option('quiet', false) === true && $this->option('mark') === null) {
            throw $place->mistake("{$this->named()} is quiet() and has no mark() to be seen by.");
        }
        $copy->check($place);
        return $copy;
    }

    /**
     * What a person must be allowed to do, as Access::may() is asked it.
     */
    public function does(): string
    {
        return $this->name;
    }

    /**
     * The action as it stands over a list, or null when it is not for this person at all.
     *
     * @internal
     * @return array<string, mixed>|null
     */
    public function head(Given $given, Resource $on): ?array
    {
        if (!self::may($given, $this->does(), $on, null)) {
            return null;
        }
        // One that depends on the row is there, and each row says whether it has it.
        if (!$this->dependsOnRow('visible') && !$this->shown($given)) {
            return null;
        }
        $mark = $this->option('mark');
        $color = $this->option('color');
        return [
            'name' => $this->name,
            'label' => $this->title($given),
            ...self::said([
                'mark' => $mark?->value,
                'color' => $color?->value,
                'quiet' => $this->option('quiet'),
                ...$this->describe($given),
            ]),
        ];
    }

    /**
     * What one row has of it: null for none of it, and else whether it can be used, and where it leads.
     *
     * @internal
     * @param Given $given With the row.
     * @return array{off: bool, link: string|null}|null
     */
    public function forRow(Given $given, Resource $on, Model $row): ?array
    {
        if (!$this->shown($given) || !self::may($given, $this->does(), $on, $row)) {
            return null;
        }
        $off = !(bool) $this->value('enabled', $given, true);
        return ['off' => $off, 'link' => $off ? null : $this->link($given, $row)];
    }

    /**
     * The action on the page of a row, or null when that row has none.
     *
     * @internal
     * @param Given $given With the row.
     * @return array<string, mixed>|null
     */
    public function onPage(Given $given, Resource $on, Model $row): ?array
    {
        $has = $this->forRow($given, $on, $row);
        $head = $has === null ? null : $this->head($given, $on);
        return (
            $has === null || $head === null
                ? null
                : [...$head, ...self::said(['link' => $has['link'], 'off' => $has['off']])]
        );
    }

    /**
     * Whether it can be used in a table's head, where there is no row to ask of.
     *
     * @internal
     */
    public function isOn(Given $given): bool
    {
        return (bool) $this->value('enabled', $given, true);
    }

    public function draw(Given $given): ?array
    {
        throw new \LogicException("{$this->named()} is drawn by what it stands on.");
    }

    /**
     * What it asks before it is done, if it has a form.
     *
     * @internal
     */
    public function form(): ?Form
    {
        return null;
    }

    public function title(Given $given): string
    {
        return (string) $this->value('label', $given, Words::label($this->name));
    }

    /**
     * Where it leads, when it is a link.
     */
    protected function link(Given $given, ?Model $row): ?string
    {
        return null;
    }

    /**
     * What this kind says beside the rest.
     *
     * @return array<string, mixed>
     */
    protected function describe(Given $given): array
    {
        return [];
    }

    /**
     * Refuses what could not be done here.
     */
    protected function check(Place $place): void {}

    /**
     * The options that are asked once for all rows, where there are several.
     *
     * @return list<string>
     */
    protected function once(): array
    {
        return self::ONCE;
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        $types = $place->once !== null && in_array($option, $this->once(), true) ? $place->once : $place->types;
        return $place->giving($types)->call($closure, "{$option}() of {$this->named()}");
    }

    protected function belongs(): string
    {
        return 'it is something to do, for actions(), bulkActions() or headerActions() of a table, or actions() of an infolist or of a Section in one.';
    }

    /**
     * Whether an option's closure asks about the row.
     */
    protected function dependsOnRow(string $option): bool
    {
        $call = $this->option($option);
        return $this->model !== null && $call instanceof Call && $call->takes($this->model);
    }

    private static function may(Given $given, string $do, Resource $on, ?Model $row): bool
    {
        $access = $given->named('access');
        return $access instanceof Access && $access->may($given->typed(Person::class), $do, $on, $row);
    }

    /**
     * What Block does with every option.
     */
    private function prepared(Place $place): static
    {
        return parent::prepare($place);
    }
}
