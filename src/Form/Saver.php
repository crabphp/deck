<?php

declare(strict_types=1);

namespace Crab\Deck\Form;

use Crab\Contracts\Database\Connection;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Storage\Disk;
use Crab\Deck\File\Files;
use Crab\Deck\Given;
use Crab\Deck\Input\Repeater;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Upload;
use Crab\Deck\Table\Listed;
use Crab\Deck\Table\Owner;
use Crab\Deck\Tell;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * Writes what a form holds: the row, the rows of its repeaters, its links
 * and its files, all of it or nothing. New files are there before the row
 * names them, and old ones go only once it no longer does. A row is changed
 * as it is at that moment, locked, and not as it was when it was asked for.
 *
 * @internal
 */
final readonly class Saver
{
    public function __construct(
        private Database $db,
        private Files $files,
        private Tell $tell,
    ) {}

    /**
     * @param Given $given Who saves it, with the row a related list stands on.
     * @param Model|null $row The row that is changed; null for a new one.
     * @param Owner|null $owner Whose a new row is, in a related list.
     * @param (\Closure(): OpenForm)|null $again Finds the form of the row that is changed once more, as this person may; throws when it is not theirs to change any more.
     */
    public function save(
        Listed $listed,
        Form $form,
        Filled $filled,
        Given $given,
        ?Model $row = null,
        ?Owner $owner = null,
        ?\Closure $again = null,
    ): Model {
        $new = $row === null;
        $with = $given->with($filled->state);
        $values = $filled->values;
        if ($listed->saving !== null) {
            $values = $listed->saving->with($with->and('values', $values));
            if (!is_array($values)) {
                throw new \LogicException($listed->resource::class . '::saving() gives no array of values.');
            }
        }
        $values = [...$values, ...($new && $owner !== null ? $owner->values($given) : [])];
        $old = $placed = [];
        $saved = null;
        $isDone = false;
        try {
            // Before the transaction, so that whatever becomes of it, there is a note of each file that says what to do.
            foreach ($filled->later as [$input, $file]) {
                if (!($input instanceof Upload && $file !== null)) {
                    continue;
                }

                $placed[$input->name] = $input->put($file, $this->files, $with);
            }
            $this->connection($listed->model)->transaction(function (Connection $db) use (
                $listed,
                $form,
                $filled,
                $given,
                $with,
                $values,
                $row,
                $new,
                $owner,
                $again,
                $placed,
                &$old,
                &$saved,
                &$isDone,
            ): void {
                // The first of what waits for the commit, so that it is known when another of it fails.
                $db->afterCommit(static function () use (&$isDone): void {
                    $isDone = true;
                });
                $class = $listed->model->model;
                $row = match (true) {
                    $row === null => new $class(),
                    $again === null => $row,
                    default => $this->now($listed, $row, $again, $filled),
                };
                foreach ($filled->later as [$input, $file]) {
                    if (!$input instanceof Upload || $input->isStored()) {
                        continue;
                    }
                    $was = $new ? null : $input->pathOf($row, $given);
                    $file?->settle();
                    $values[$input->name] = $placed[$input->name] ?? $input->none();
                    if ($was !== null) {
                        $old[] = [$input->diskOf($this->files), $was];
                    }
                }
                $row = $this->write($form, $row, $values, $with);
                foreach ($filled->later as $one) {
                    [$input, $value] = $one;
                    match (true) {
                        $input instanceof Repeater => $input->write($row, $value, $one[2] ?? [], $given),
                        $input instanceof Select => $input->link($row, $value),
                        // A new row had no file to take away.
                        $input instanceof Upload && $input->isStored() && ($value !== null || !$new) => $input->hand(
                            $value,
                            $placed[$input->name] ?? null,
                            $with->with($row),
                        ),
                        default => null,
                    };
                }
                if ($new && $owner !== null) {
                    $owner->link($given, $listed->keyOf($row));
                }
                $saved = $row;
            });
        } catch (\Throwable $error) {
            if (!$isDone || $saved === null) {
                foreach ($filled->files as $file) {
                    $file->undo();
                }
                throw $this->explained($error, $listed, $form, $filled, $given);
            }
            $this->tell->failed('What was to follow a save failed', $error);
        }
        $this->clear($old);
        $this->quietly('Forgetting a file that is saved', fn() => $this->files->done(...array_values($filled->files)));
        return $saved;
    }

    /**
     * Deletes a row, and then the files that its form keeps on a disk and that only it named.
     */
    public function delete(Model $row, Listed $listed, Given $given, ?Form $form = null): void
    {
        $old = [];
        foreach ($form?->fields() ?? [] as $input) {
            $path = $input instanceof Upload && !$input->isStored() ? $input->pathOf($row, $given) : null;
            if ($path !== null && $input instanceof Upload) {
                $old[] = [$input->diskOf($this->files), $path];
            }
        }
        $this->connection($listed->model)->transaction(static fn() => $row->delete());
        $this->clear($old);
    }

    /**
     * The row as it is now and stays until all is written, once it is found that nobody changed what this form changes.
     *
     * @param \Closure(): OpenForm $again
     */
    private function now(Listed $listed, Model $row, \Closure $again, Filled $filled): Model
    {
        // The lock is the first read of the transaction, so that what is read after it is not from before a wait.
        $row::query()
            ->where((string) $listed->model->key?->column, $listed->keyOf($row))
            ->lockForUpdate()
            ->first();
        $open = $again();
        $now = $open->row ?? throw new \LogicException('The form of a row was found without one.');
        ($filled->unchanged)($now, $open->spot->toArray());
        return $now;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function write(Form $form, Model $row, array $values, Given $given): Model
    {
        $own = $form->saving();
        if ($own === null) {
            return $row->save($values);
        }
        $answer = $own->with($given->with($row)->and('values', $values));
        $saved = $answer instanceof Model ? $answer : $row;
        return $saved->stored()
            ? $saved
            : throw new \LogicException(
                'saveWith() left the row unsaved: call save() on the row it is given, or return the one it saved.',
            );
    }

    /**
     * What to say of an error of the database that is the form's and not ours: another took the value meanwhile, or a
     * column is too short for it.
     */
    private function explained(\Throwable $error, Listed $listed, Form $form, Filled $filled, Given $given): \Throwable
    {
        $message = $error->getMessage();
        if (preg_match('/unique constraint failed|duplicate entry/i', $message) === 1) {
            try {
                ($filled->again)();
            } catch (Invalid $invalid) {
                return $invalid;
            }
            return $error;
        }
        if (preg_match("/data too long for column '([^']+)'/i", $message, $match) !== 1) {
            return $error;
        }
        $name = array_find(
            $listed->model->columns,
            static fn(DescribedColumn $column): bool => $column->column === $match[1],
        )?->name;
        $input = array_find($form->fields(), static fn($input): bool => $input->name === $name);
        return (
            $input === null
                ? $error
                : new Invalid([$input->name => ["{$input->heading($given)} is longer than can be kept."]])
        );
    }

    /**
     * @param list<array{Disk, string}> $files
     */
    private function clear(array $files): void
    {
        foreach ($files as [$disk, $path]) {
            $this->quietly("Taking away the old file {$path}", static fn() => $disk->delete($path));
        }
    }

    /**
     * What follows a save that is done, or an error that is told: it must not hide either.
     */
    private function quietly(string $what, \Closure $do): void
    {
        try {
            $do();
        } catch (\Throwable $error) {
            $this->tell->failed($what . ' failed', $error);
        }
    }

    private function connection(Description $model): Connection
    {
        return $model->database === null ? $this->db : $this->db->connection($model->database);
    }
}
