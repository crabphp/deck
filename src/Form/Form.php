<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Input\Input;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Group;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Person;
use Crab\Deck\Place;

/**
 * The fields someone fills in, and how they are laid out. It is described
 * once and answers every request: what one person has written so far is a
 * State, made for the request.
 */
final class Form
{
    /**
     * The families of block that may stand in a form.
     */
    public const array FAMILIES = [Layout::class, Input::class];

    /**
     * @var list<Block>
     */
    private array $blocks = [];

    public function schema(Block ...$blocks): self
    {
        $copy = clone $this;
        $copy->blocks = array_values($blocks);
        return $copy;
    }

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    public function prepare(Place $place): self
    {
        $copy = clone $this;
        $copy->blocks = [];
        foreach ($this->blocks as $index => $block) {
            $copy->blocks[] = $block->prepare($place->child($index));
        }
        $names = [];
        foreach (self::inputs(self::all($copy->blocks)) as $input) {
            if (isset($names[$input->name])) {
                throw $place->mistake("two fields write \"{$input->name}\"; keep one.");
            }
            $names[$input->name] = true;
        }
        return $copy;
    }

    /**
     * An empty form, as the browser is sent it.
     *
     * @return array<string, mixed>
     */
    public function open(Person $person): array
    {
        $given = new Given([], $person);
        $on = $this->present($given);
        $values = [];
        foreach (self::inputs(self::all($this->blocks)) as $input) {
            $values[$input->name] = null;
        }
        $sent = [];
        foreach (self::inputs($on) as $input) {
            $sent[$input->name] = $input->start($given);
            $values[$input->name] = $input->accept($sent[$input->name]);
        }
        return [
            'blocks' => array_values(array_filter(
                array_map(static fn(Block $block): ?array => $block->draw($given), $this->blocks),
                static fn(?array $block): bool => $block !== null,
            )),
            'values' => (object) $sent,
            'state' => $this->state($on, new State($values), $person),
        ];
    }

    /**
     * Answers a change: runs what the changed fields say, and tells what was
     * set and what is shown, required and offered now.
     *
     * @param array<string, mixed> $sent Every field's value.
     * @param list<mixed> $changed The live fields that changed.
     * @param list<mixed> $byHand The fields the person has changed themselves.
     * @return array{set: object, state: array<string, mixed>}
     * @throws Refused for a name this person's form does not have.
     */
    public function change(Person $person, array $sent, array $changed, array $byHand): array
    {
        $on = $this->present(new Given([], $person));
        $inputs = [];
        foreach (self::inputs($on) as $input) {
            $inputs[$input->name] = $input;
        }
        foreach ([...array_keys($sent), ...$changed, ...$byHand] as $name) {
            if (!is_string($name) || !isset($inputs[$name])) {
                throw new Refused('This form has no field ' . self::quoted($name) . '.');
            }
        }
        foreach ($changed as $name) {
            if (!$inputs[$name]->isLive()) {
                throw new Refused("The field \"{$name}\" is not live.");
            }
        }
        $values = [];
        foreach (self::inputs(self::all($this->blocks)) as $input) {
            // A field that is not on this person's form is known to the closures, and holds nothing.
            $values[$input->name] = null;
        }
        foreach ($inputs as $name => $input) {
            if (!array_key_exists($name, $sent)) {
                throw new Refused("The field \"{$name}\" is missing.");
            }
            try {
                $values[$name] = $input->accept($sent[$name]);
            } catch (\InvalidArgumentException $error) {
                throw new Refused("The field \"{$name}\" {$error->getMessage()}.", previous: $error);
            }
        }
        $state = new State($values, $byHand);
        $given = new Given([], $person, $state);
        foreach (array_unique($changed) as $name) {
            $inputs[$name]->changed($given);
        }
        $this->dropWhatIsNotOffered($on, $given, $state);
        $set = [];
        foreach ($state->changes() as $name) {
            $value = isset($inputs[$name]) ? $inputs[$name]->send($state->{$name}) : null;
            if ($value !== null && $value !== $sent[$name]) {
                $set[$name] = $value;
            }
        }
        return ['set' => (object) $set, 'state' => $this->state($on, $state, $person)];
    }

    /**
     * A choice made from what was offered before is no choice now. Dropping
     * one may change what another offers, so it is asked again until nothing changes.
     *
     * @param list<array{Block, list<Block>}> $on
     */
    private function dropWhatIsNotOffered(array $on, Given $given, State $state): void
    {
        $selects = array_filter(self::inputs($on), static fn(Input $input): bool => $input instanceof Select);
        foreach ($selects as $_) {
            $dropped = false;
            foreach ($selects as $select) {
                $value = $select->send($state->{$select->name});
                if ($value !== '' && !in_array($value, array_column($select->offered($given), 'value'), true)) {
                    $state->set($select->name, null);
                    $dropped = true;
                }
            }
            if (!$dropped) {
                return;
            }
        }
    }

    /**
     * @param list<array{Block, list<Block>}> $on
     * @return array{hidden: list<string>, required: list<string>, options: object, switches: object}
     */
    private function state(array $on, State $state, Person $person): array
    {
        $given = new Given([], $person, $state);
        $shown = self::shown($on, $given);
        $options = $switches = [];
        foreach ($on as [$block, $around]) {
            if (self::isHidden($block, $around, $shown['hidden'])) {
                continue;
            }
            if ($block instanceof Select && $block->changing()) {
                $options[$block->name] = $block->offered($given);
            }
            if ($block instanceof Toggle && $block->isLive()) {
                // What the browser may do at once when it is switched, before the server has answered.
                $yes = self::shown($on, new Given([], $person, $state->if($block->name, true)));
                $no = self::shown($on, new Given([], $person, $state->if($block->name, false)));
                if ($yes !== $no) {
                    $switches[$block->name] = ['on' => $yes, 'off' => $no];
                }
            }
        }
        return [...$shown, 'options' => (object) $options, 'switches' => (object) $switches];
    }

    /**
     * @param list<array{Block, list<Block>}> $on
     * @return array{hidden: list<string>, required: list<string>}
     */
    private static function shown(array $on, Given $given): array
    {
        $hidden = $required = [];
        foreach ($on as [$block, $around]) {
            if ($block->conditional() && !$block->shown($given)) {
                $hidden[] = $block->id();
            }
            if ($block instanceof Input && !self::isHidden($block, $around, $hidden) && $block->isRequired($given)) {
                $required[] = $block->name;
            }
        }
        return ['hidden' => $hidden, 'required' => $required];
    }

    /**
     * @param list<Block> $around
     * @param list<string> $hidden
     */
    private static function isHidden(Block $block, array $around, array $hidden): bool
    {
        foreach ([$block, ...$around] as $one) {
            if (in_array($one->id(), $hidden, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The blocks that are on this person's form, shown now or not, each with those it is in.
     *
     * @return list<array{Block, list<Block>}>
     */
    private function present(Given $given): array
    {
        return self::all($this->blocks, static fn(Block $block): bool => $block->present($given));
    }

    /**
     * Every block of a form, a layout before what is in it, each with the layouts it is in.
     *
     * @param list<Block> $blocks
     * @param list<Block> $around
     * @return list<array{Block, list<Block>}>
     */
    private static function all(array $blocks, ?\Closure $which = null, array $around = []): array
    {
        $all = [];
        foreach ($blocks as $block) {
            if ($which !== null && !$which($block)) {
                continue;
            }
            $all[] = [$block, $around];
            if ($block instanceof Group) {
                $all = [...$all, ...self::all($block->blocks(), $which, [...$around, $block])];
            }
        }
        return $all;
    }

    /**
     * @param list<array{Block, list<Block>}> $blocks
     * @return list<Input>
     */
    private static function inputs(array $blocks): array
    {
        return array_values(array_filter(
            array_column($blocks, 0),
            static fn(Block $block): bool => $block instanceof Input,
        ));
    }

    /**
     * A name as it was sent, short enough to repeat.
     */
    private static function quoted(mixed $name): string
    {
        return is_scalar($name) ? '"' . mb_strimwidth((string) $name, 0, 60, '…') . '"' : 'of that name';
    }
}
