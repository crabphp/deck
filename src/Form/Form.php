<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\File\File;
use Crab\Deck\File\Files;
use Crab\Deck\Given;
use Crab\Deck\Input\Checking;
use Crab\Deck\Input\Choice;
use Crab\Deck\Input\Input;
use Crab\Deck\Input\Repeater;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Input\Upload;
use Crab\Deck\Layout\Group;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Tide\Model;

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
    private Call|\Closure|string|null $saveWith = null;

    /**
     * @var list<string>
     */
    private array $without = [];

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
            $prepared = $block->prepare($place->child($index));
            $kept = $this->without === [] ? $prepared : self::keeping($prepared, $this->without);
            if ($kept !== null) {
                $copy->blocks[] = $kept;
            }
        }
        if ($this->saveWith !== null && $place->model !== null && !$this->saveWith instanceof Call) {
            $copy->saveWith = $place->giving([$place->model->model, State::class, ...$place->types])->call(
                $this->saveWith,
                'saveWith()',
                ['values'],
            );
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
     * The form as the browser is sent it when it is opened.
     *
     * @param Given $given Who asks, with the row where the form's closures are given one.
     * @param array<string, string> $place Which form it is, for the address of a file in it.
     * @param Model|null $row The row it changes; null for a new one, and for the form of an action.
     * @param array<string, mixed> $fill What it starts with in place of the fields' defaults, as PHP holds it.
     * @return array{blocks: list<array<string, mixed>>, values: object, state: array<string, mixed>, files?: object}
     */
    public function open(Given $given, Files $files, array $place = [], ?Model $row = null, array $fill = []): array
    {
        $on = $this->present($given);
        $values = $sent = $held = [];
        foreach (self::inputs(self::all($this->blocks)) as $input) {
            $values[$input->name] = null;
        }
        $unknown = array_diff_key($fill, $values);
        if ($unknown !== []) {
            throw new \LogicException(
                'fill() names "' . array_key_first($unknown) . '", which is no field of the form.',
            );
        }
        foreach (self::inputs($on) as $input) {
            $name = $input->name;
            $sent[$name] = match (true) {
                array_key_exists($name, $fill) => $input->send($fill[$name]),
                $row !== null => $input->read($row),
                default => $input->start($given),
            };
            if ($input instanceof Repeater) {
                $sent[$name] = $input->only($sent[$name], $given);
            }
            $has = $input instanceof Upload && $row !== null ? $input->held($row, $given, $files, $place) : null;
            if ($has !== null) {
                $sent[$name] = [$has['id']];
                $held[$has['id']] = $has;
            }
            $values[$name] = $input->accept($sent[$name]);
        }
        return [
            'blocks' => array_values(array_filter(
                array_map(static fn(Block $block): ?array => $block->draw($given), $this->blocks),
                static fn(?array $block): bool => $block !== null,
            )),
            'values' => (object) self::plain($sent),
            'state' => $this->state($on, new State($values, new: $row === null), $given),
            ...($held === [] ? [] : ['files' => (object) $held]),
        ];
    }

    /**
     * Answers a change: runs what the changed fields say, and tells what was
     * set and what is shown, required and offered now.
     *
     * @param array<string, mixed> $sent Every field's value.
     * @param list<mixed> $changed The live fields that changed.
     * @param list<mixed> $byHand The fields the person has changed themselves.
     * @param bool $new Whether it is for a new row.
     * @return array{set: object, state: array<string, mixed>}
     * @throws Refused for a name this person's form does not have.
     */
    public function change(Given $given, array $sent, array $changed, array $byHand, bool $new = true): array
    {
        [$on, $inputs, $values] = $this->take($given, $sent, [...$changed, ...$byHand]);
        foreach ($changed as $name) {
            if (!$inputs[$name]->isLive()) {
                throw new Refused("The field \"{$name}\" is not live.");
            }
        }
        $state = new State($values, $byHand, $new);
        $with = $given->with($state);
        foreach (array_unique($changed) as $name) {
            $inputs[$name]->changed($with);
        }
        $this->dropWhatIsNotOffered($on, $with, $state);
        $set = [];
        foreach ($state->changes() as $name) {
            $value = isset($inputs[$name]) ? $inputs[$name]->send($state->{$name}) : null;
            if ($value !== null && $value !== $sent[$name]) {
                $set[$name] = $value;
            }
        }
        return ['set' => (object) self::plain($set), 'state' => $this->state($on, $state, $given)];
    }

    /**
     * Checks a form that is sent to be saved or done, and gives what is to be written.
     *
     * @param string $form What it is called, for the files that were sent for it.
     * @param list<mixed>|null $changed The fields that are not as the form opened; null when all are to be written.
     * @param Model|null $row The row it changes.
     * @param array<array-key, mixed> $opened What each field that changed held when the form was opened, as it was sent then.
     * @throws Refused for a name this person's form does not have.
     * @throws Invalid for what is not filled in as it asks.
     */
    public function check(
        Given $given,
        Files $files,
        string $form,
        array $sent,
        ?array $changed = null,
        ?Model $row = null,
        array $opened = [],
    ): Filled {
        [$on, $inputs, $values] = $this->take($given, $sent, $changed ?? []);
        $first = new State($values, new: $row === null);
        foreach ($inputs as $name => $input) {
            $values[$name] = $input->cleaned($values[$name], $given->with($first));
        }
        $state = new State($values, new: $row === null);
        $with = $given->with($state);
        $had = $gone = [];
        foreach ($row === null ? [] : $inputs as $name => $input) {
            if (!in_array($name, $changed ?? [], true)) {
                continue;
            }
            $had[$name] = $this->had($input, $opened);
            if ($input instanceof Repeater) {
                [$values[$name], $gone[$name]] = $input->since($values[$name], $had[$name], $given->with($first));
            }
        }
        $checking = new Checking($with, $row, $files, $form, gone: $gone);
        $hidden = self::shown($on, $with)['hidden'];
        $problems = $columns = $later = $told = $sentFiles = $written = [];
        foreach ($on as [$block, $around]) {
            // What is hidden is not this person's to write now, whatever was sent for it.
            if (!$block instanceof Input || self::isHidden($block, $around, $hidden)) {
                continue;
            }
            $value = $values[$block->name];
            $writes = $changed === null || in_array($block->name, $changed, true);
            $blank = $block->isBlank($value);
            if (
                $blank
                && ($block->isRequired($with) && ($writes || !$block->isHidden()) || $writes && !$block->mayBeBlank())
            ) {
                $problems[$block->name] = ["{$block->heading($with)} is required."];
                continue;
            }
            if (!$writes) {
                continue;
            }
            foreach ($blank ? [] : $block->problems($value, $checking) as $path => $wrong) {
                $problems[$path === '' ? $block->name : "{$block->name}.{$path}"] = $wrong;
            }
            $written[$block->name] = $block;
            if ($block instanceof Upload) {
                $file = $this->fileOf($block, $value, $checking);
                if ($file === false) {
                    // It is the one the row has already.
                    continue;
                }
                $later[] = [$block, $file];
                if ($file !== null) {
                    $sentFiles[$block->name] = $file;
                }
                $told[$block->name] = $file?->name;
                continue;
            }
            $typed = $block->typed($value);
            if ($block->isAfter()) {
                $later[] = [$block, $value, $gone[$block->name] ?? []];
            } else {
                $columns[$block->name] = $typed;
            }
            if (!$block->isHidden()) {
                $told[$block->name] = $typed;
            }
        }
        if ($problems !== []) {
            throw new Invalid($problems);
        }
        return new Filled(
            $state,
            $columns,
            $later,
            $sentFiles,
            $told,
            array_keys($values),
            fn(): Filled => $this->check($given, $files, $form, $sent, $changed, $row, $opened),
            static function (Model $now, array $place) use ($written, $values, $had, $gone, $given, $files): void {
                $still = array_intersect_key($written, $had);
                self::unchanged($still, $values, $had, $gone, $now, $given->with($now), $files, $place);
            },
        );
    }

    /**
     * Whether the fields that are to be written still hold what they did when the form was opened, or hold what is to
     * be written already.
     *
     * @param array<string, Input> $written
     * @param array<string, mixed> $values What is to be written.
     * @param array<string, mixed> $had What each held.
     * @param array<string, list<string>> $gone The rows of repeaters that are to be deleted.
     * @param array<string, string> $place Which form it is, for the address of a file in it.
     * @throws Meanwhile
     */
    private static function unchanged(
        array $written,
        array $values,
        array $had,
        array $gone,
        Model $row,
        Given $given,
        Files $files,
        array $place,
    ): void {
        $fields = $now = $held = $options = [];
        foreach ($written as $name => $input) {
            if ($input instanceof Repeater) {
                [$wrong, $base] = $input->meanwhile($values[$name], $gone[$name] ?? [], $had[$name], $row, $given);
                if ($wrong !== []) {
                    $fields = [...$fields, ...$wrong];
                    $now[$name] = $base;
                }
                continue;
            }
            $file = $input instanceof Upload ? $input->held($row, $given, $files, $place) : null;
            $is = $input instanceof Upload ? array_column(array_filter([$file]), 'id') : $input->read($row);
            // As the browser would send it back, which is how the other two are held.
            $same = $input->send($input->accept($is));
            if ($same === $input->send($had[$name]) || $same === $input->send($values[$name])) {
                continue;
            }
            $fields[$name] = [self::meanwhile($input->heading($given), $input->inWords($is, $given))];
            $now[$name] = $is;
            if ($file !== null) {
                $held[$file['id']] = $file;
            }
            if ($input instanceof Select && $input->isSearched()) {
                $options[$name] = $input->chosen((array) $is);
            }
        }
        if ($fields !== []) {
            throw new Meanwhile($fields, [
                'values' => (object) self::plain($now),
                ...($held === [] ? [] : ['files' => (object) $held]),
                ...($options === [] ? [] : ['options' => (object) $options]),
            ]);
        }
    }

    /**
     * @internal
     * @param string|null $now What it holds, when that is short enough to be said.
     */
    public static function meanwhile(string $label, ?string $now): string
    {
        return $now === ''
            ? "{$label} was emptied by someone else meanwhile."
            : "{$label} was changed by someone else meanwhile" . ($now === null ? '.' : ", to “{$now}”.");
    }

    /**
     * What a select that is searched offers, by the field's name, or by "releases.system" for one in a repeater.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(string $field, string $search, Given $given): array
    {
        foreach (self::inputs($this->present($given)) as $input) {
            $found = array_find(
                $input instanceof Repeater ? $input->inputsFor($given) : [$input],
                static fn(Input $one): bool => (
                    ($input === $one ? $one->name : "{$input->name}.{$one->name}") === $field
                ),
            );
            if ($found instanceof Select && $found->isOfModels()) {
                return $found->found($search, $given);
            }
        }
        throw new Refused('This form has no field ' . Refused::quoted($field) . ' to search in.');
    }

    /**
     * A field for a file, when this person's form has it.
     */
    public function upload(string $field, Given $given): Upload
    {
        foreach (self::inputs($this->present($given)) as $input) {
            if ($input instanceof Upload && $input->name === $field) {
                return $input;
            }
        }
        throw new Refused('This form has no field ' . Refused::quoted($field) . ' for a file.');
    }

    /**
     * Every field, whoever has it.
     *
     * @internal
     * @return list<Input>
     */
    public function fields(): array
    {
        return self::inputs(self::all($this->blocks));
    }

    /**
     * How a row is saved: a class of the application's with handle(), or a closure, in place of the model's own save().
     * It is given the row, new or as it is now, `array $values` by property, the State, the person and any service, and
     * leaves the row saved:
     *
     *     $form->schema(...)->saveWith(SaveGame::class)
     *
     * It runs in a transaction, with the rows of the form's repeaters and its files.
     *
     * @param \Closure|class-string $save
     */
    public function saveWith(\Closure|string $save): self
    {
        $copy = clone $this;
        $copy->saveWith = $save;
        return $copy;
    }

    /**
     * @internal
     */
    public function saving(): ?Call
    {
        return $this->saveWith instanceof Call ? $this->saveWith : null;
    }

    /**
     * The same form without the fields that write these properties, as something else says what they hold.
     *
     * @internal
     * @param list<string> $names
     */
    public function without(array $names): self
    {
        $copy = clone $this;
        $copy->without = $names;
        return $copy;
    }

    /**
     * Every field's value as PHP holds it, with the blocks this person has.
     *
     * @param array<string, mixed> $sent
     * @param list<mixed> $named Further names that must be fields.
     * @return array{list<array{Block, list<Block>}>, array<string, Input>, array<string, mixed>}
     */
    private function take(Given $given, array $sent, array $named): array
    {
        $on = $this->present($given);
        $inputs = [];
        foreach (self::inputs($on) as $input) {
            $inputs[$input->name] = $input;
        }
        foreach ([...array_keys($sent), ...$named] as $name) {
            if (!is_string($name) || !isset($inputs[$name])) {
                throw new Refused('This form has no field ' . Refused::quoted($name) . '.');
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
            if ($input instanceof Repeater && $input->only($values[$name], $given) !== $values[$name]) {
                throw new Refused("The field \"{$name}\" has a field that is not on this form.");
            }
        }
        return [$on, $inputs, $values];
    }

    /**
     * What a field held when the form was opened, as the browser sends it back.
     *
     * @param array<array-key, mixed> $opened
     */
    private function had(Input $input, array $opened): mixed
    {
        if (!array_key_exists($input->name, $opened)) {
            throw new Refused("Nothing says what \"{$input->name}\" held when the form was opened.");
        }
        try {
            return $input->accept($opened[$input->name]);
        } catch (\InvalidArgumentException $error) {
            throw new Refused("What \"{$input->name}\" held {$error->getMessage()}.", previous: $error);
        }
    }

    /**
     * The file a field was sent, null when it is empty now, and false when it is the one the row has.
     */
    private function fileOf(Upload $upload, mixed $value, Checking $checking): File|false|null
    {
        $id = is_array($value) ? $value[0] ?? null : null;
        if (!is_string($id)) {
            return null;
        }
        $path = $checking->row === null ? null : $upload->pathOf($checking->row, $checking->given);
        if ($path !== null && $id === Upload::idOf($path)) {
            return false;
        }
        return $checking->files->find($id, $checking->given->typed(Person::class), "{$checking->form} {$upload->name}");
    }

    /**
     * A block without the fields that write these properties; null when it is one, or nothing is left in it.
     *
     * @param list<string> $without
     */
    private static function keeping(Block $block, array $without): ?Block
    {
        if ($block instanceof Input) {
            return in_array($block->name, $without, true) ? null : $block;
        }
        if (!$block instanceof Group || $block->blocks() === []) {
            return $block;
        }
        $kept = array_filter(array_map(static fn(Block $one): ?Block => self::keeping(
            $one,
            $without,
        ), $block->blocks()));
        return $kept === [] ? null : $block->holding(array_values($kept));
    }

    /**
     * What a repeater starts a row with is an object, be it empty.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function plain(array $values): array
    {
        foreach ($values as $name => $value) {
            if (!is_array($value) || !is_array($value[0] ?? null)) {
                continue;
            }
            $values[$name] = array_map(static fn(array $row): array => [
                ...$row,
                'values' => (object) $row['values'],
            ], $value);
        }
        return $values;
    }

    /**
     * A choice made from what was offered before is no choice now. Dropping
     * one may change what another offers, so it is asked again until nothing changes.
     *
     * @param list<array{Block, list<Block>}> $on
     */
    private function dropWhatIsNotOffered(array $on, Given $given, State $state): void
    {
        $selects = array_filter(self::inputs($on), static fn(Input $input): bool => $input instanceof Choice);
        foreach ($selects as $_) {
            $dropped = false;
            foreach ($selects as $select) {
                $value = (array) $select->send($state->{$select->name});
                $values = array_values(array_filter($value, static fn(mixed $one): bool => $one !== ''));
                // Other models do not come and go with the form, and each would be a question to the database.
                if ($values === [] || $select instanceof Select && $select->isOfModels()) {
                    continue;
                }
                $offered = $select->offersOf($values, $given);
                if (count($offered) !== count($values)) {
                    $state->set($select->name, is_array($select->send(null)) ? $offered : null);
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
    private function state(array $on, State $state, Given $given): array
    {
        $given = $given->with($state);
        $shown = self::shown($on, $given);
        $options = $switches = [];
        foreach ($on as [$block, $around]) {
            if (self::isHidden($block, $around, $shown['hidden'])) {
                continue;
            }
            if ($block instanceof Select && $block->changing()) {
                $options[$block->name] = $block->offered($given);
            } elseif ($block instanceof Select && $block->isSearched()) {
                $options[$block->name] = $block->chosen((array) $block->send($state->{$block->name}));
            }
            if ($block instanceof Repeater) {
                $options = [...$options, ...$block->chosen($state->{$block->name} ?? [], $given)];
            }
            if ($block instanceof Toggle && $block->isLive()) {
                // What the browser may do at once when it is switched, before the server has answered.
                $yes = self::shown($on, $given->with($state->if($block->name, true)));
                $no = self::shown($on, $given->with($state->if($block->name, false)));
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
            if (!$block instanceof Input || self::isHidden($block, $around, $hidden)) {
                continue;
            }
            if ($block->isRequired($given)) {
                $required[] = $block->name;
            }
            if ($block instanceof Repeater) {
                $required = [...$required, ...$block->requiredOf($given)];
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
}
