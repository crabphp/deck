<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Http\HttpError;
use Crab\Deck\Changed;
use Crab\Deck\DescribedResource;
use Crab\Deck\File\Files;
use Crab\Deck\Form\Filled;
use Crab\Deck\Form\Saver;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Person;
use Crab\Deck\Refused;
use Crab\Deck\Resource;
use Crab\Deck\Show\Address;
use Crab\Deck\Tell;
use Crab\Http\HttpException;
use Crab\Tide\Model;
use Crab\Validation\Data;

/**
 * Does an action, to the rows it is asked for: each is read again within
 * the person's reach, and asked again whether the action is for it. Of one
 * row an error is the answer; of several it is said of the row it is about, and the others go on.
 *
 * @internal
 */
final readonly class Doer
{
    public const string GONE = 'This cannot be done any more: something changed since it was shown.';
    private const string OFF = 'This cannot be done now.';
    private const string BROKE = 'Something went wrong. It is in the log.';

    /**
     * Rows in one request. No page of a list has more.
     */
    private const int MOST = 200;

    public function __construct(
        private Panel $panel,
        private Files $files,
        private Saver $saver,
        private Runs $runs,
        private Tell $tell,
    ) {}

    /**
     * @param list<string> $keys
     * @param array<string, mixed>|null $sent The form's values.
     * @return array<string, mixed> Done, as the browser is told it.
     */
    public function do(Found $found, array $keys, ?array $sent): array
    {
        $action = $found->act;
        if (
            !$action instanceof Action
            || $action instanceof CreateAction && $action->form() === null && !$action->runs()
        ) {
            throw new Refused('This action leads somewhere, and is not done here.');
        }
        self::check($found, $keys);
        if ($found->isOfNone()) {
            return $action->isOn($found->given)
                ? $this->toNone($found, $action, $sent)
                : throw new HttpException(409, self::OFF);
        }
        $rows = $found->rows($keys);
        return $found->spot->at === Act::BULK
            ? $this->toMany($found, $action, $keys, $rows, $sent)
            : $this->toOne($found, $action, $rows[$keys[0]] ?? null, $sent);
    }

    /**
     * Does one row of a run that was put off, and gives why it could not be done, or null. What went wrong otherwise is
     * thrown, as it may go well another time.
     *
     * @param array<string, mixed>|null $sent
     */
    public function later(Found $found, ?string $key, ?array $sent): ?string
    {
        $action = $found->act;
        if (!$action instanceof Action) {
            return self::GONE;
        }
        $row = $key === null ? null : $found->rows([$key])[$key] ?? null;
        if ($key !== null && $row === null) {
            return self::missing($found);
        }
        try {
            $given = $row === null ? $found->given : $found->given->with($row);
            $why = $row === null ? null : $this->refused($found, $given, $row);
            if ($why !== null) {
                return $why;
            }
            $filled = $this->filled($found, $action, $given, $sent);
            $this->perform($found, $action, $given, $row, $filled);
            return null;
        } catch (HttpError $error) {
            return $error->status < 500 ? $error->getMessage() : throw $error;
        }
    }

    /**
     * What is said of an error of a row that is not tried again.
     */
    public function broke(Act $action, \Throwable $error): string
    {
        return $this->said($error, $action);
    }

    /**
     * @param array<string, mixed>|null $sent
     * @return array<string, mixed>
     */
    private function toNone(Found $found, Action $action, ?array $sent): array
    {
        $filled = $this->filled($found, $action, $found->given, $sent);
        if ($action->isQueued()) {
            return $this->runs->begin($found, $action, [], $sent);
        }
        $done = $this->perform($found, $action, $found->given, null, $filled);
        return $this->told($done, $this->message($done, $action, $found->given, null, $filled));
    }

    /**
     * @param array<string, mixed>|null $sent
     * @return array<string, mixed>
     */
    private function toOne(Found $found, Action $action, ?Model $row, ?array $sent): array
    {
        if ($row === null) {
            throw new HttpException(404, self::missing($found));
        }
        $given = $found->given->with($row);
        $why = $this->refused($found, $given, $row);
        if ($why !== null) {
            throw new HttpException(409, $why);
        }
        $filled = $this->filled($found, $action, $given, $sent);
        if ($action->isQueued()) {
            return $this->runs->begin($found, $action, [$row], $sent);
        }
        $page = $found->listed()->address();
        $done = $this->perform($found, $action, $given, $row, $filled);
        // A page whose row is gone has nothing more to show.
        $left =
            $found->spot->at === Act::PAGE
            && $done->to === null
            && $found->page instanceof DescribedResource
            && $found->page->find((string) $found->spot->key, $found->given) === null;
        return $this->told(
            $left ? new Done($done->message, $page) : $done,
            $this->message($done, $action, $given, $row, $filled),
        );
    }

    /**
     * @param list<string> $keys
     * @param array<string, Model> $rows
     * @param array<string, mixed>|null $sent
     * @return array<string, mixed>
     */
    private function toMany(Found $found, Action $action, array $keys, array $rows, ?array $sent): array
    {
        $filled = $this->filled($found, $action, $found->given, $sent);
        $listed = $found->listed();
        $failed = $ready = [];
        foreach ($keys as $key) {
            $row = $rows[$key] ?? null;
            $why = $row === null ? self::missing($found) : $this->refused($found, $found->given->with($row), $row);
            if ($why !== null || $row === null) {
                $failed[] = [
                    'key' => $key,
                    'title' => $row === null ? "{$listed->one} {$key}" : $listed->titleOf($row, $found->given),
                    'message' => (string) $why,
                ];
                continue;
            }
            $ready[$key] = $row;
        }
        if ($action->isQueued() && $ready !== []) {
            return [...$this->runs->begin($found, $action, array_values($ready), $sent), ...self::failed($failed)];
        }
        $last = new Done();
        if ($action->takesAll() && $ready !== []) {
            $last = $this->performAll($found, $action, $ready, $filled);
        } else {
            foreach ($ready as $key => $row) {
                // Its title is asked before, as it may be gone after.
                $title = $listed->titleOf($row, $found->given);
                try {
                    $last = $this->perform($found, $action, $found->given->with($row), $row, $filled);
                } catch (\Throwable $error) {
                    $failed[] = ['key' => (string) $key, 'title' => $title, 'message' => $this->said($error, $action)];
                }
            }
        }
        $count = count($keys);
        $done = $count - count($failed);
        $message = $action->takesAll() && $last->message !== null
            ? $last->message
            : $action->counted($action->title($found->given), $done, $count, $listed->counted($count));
        return [
            ...$this->told($count === 1 || $action->takesAll() ? $last : new Done(), $message),
            ...self::failed($failed),
        ];
    }

    private function perform(Found $found, Action $action, Given $given, ?Model $row, ?Filled $filled): Done
    {
        // What it was called, as the row may be gone or called otherwise after.
        $title = $row === null ? '' : $found->listed()->titleOf($row, $given);
        $key = $row === null ? null : $found->listed()->keyOf($row);
        $with = $given->with($this->data($filled));
        $done = $this->held($filled, fn(): Done => $action->perform(
            $row === null ? $with : $with->and('rows', [$row]),
            $this->doing($found, $filled),
        ));
        $this->tell->say(
            new Changed(
                $given->typed(Person::class),
                $action->does(),
                $found->on()::class,
                $key,
                $title,
                $filled->told ?? [],
            ),
        );
        return $done;
    }

    /**
     * @param array<string, Model> $rows
     */
    private function performAll(Found $found, Action $action, array $rows, ?Filled $filled): Done
    {
        $listed = $found->listed();
        $titles = array_map(static fn(Model $row): string => $listed->titleOf($row, $found->given), $rows);
        $done = $this->held($filled, fn(): Done => $action->perform(
            $found->given->with($this->data($filled))->and('rows', array_values($rows)),
            $this->doing($found, $filled),
        ));
        foreach ($rows as $key => $row) {
            $this->tell->say(
                new Changed(
                    $found->given->typed(Person::class),
                    $action->does(),
                    $listed->resource::class,
                    $found->source()->key((string) $key),
                    $titles[$key],
                    $filled->told ?? [],
                ),
            );
        }
        return $done;
    }

    /**
     * What Deck's own actions work with, all of which are about rows of a resource.
     */
    private function doing(Found $found, ?Filled $filled): ?Doing
    {
        $listed = $found->on() instanceof Resource ? $found->listed() : null;
        $form = $listed === null ? null : $this->panel->resource($listed->name)?->form;
        return $listed === null || $form === null ? null : new Doing($this->saver, $listed, $filled, $form);
    }

    /**
     * Runs what may keep the form's files: they are done with when it ends well, and what was kept of them goes when
     * it does not.
     *
     * @param \Closure(): Done $do
     */
    private function held(?Filled $filled, \Closure $do): Done
    {
        $files = array_values($filled->files ?? []);
        try {
            $done = $do();
            foreach ($files as $file) {
                $file->mustBeKept();
            }
        } catch (\Throwable $error) {
            foreach ($files as $file) {
                $file->undo();
            }
            throw $error;
        }
        $this->files->done(...$files);
        return $done;
    }

    /**
     * Why it is not done to this row; null when it is.
     */
    private function refused(Found $found, Given $given, Model $row): ?string
    {
        $has = $found->act->forRow($given, $found->on(), $row);
        return match (true) {
            $has === null => self::GONE,
            $has['off'] => self::OFF,
            default => null,
        };
    }

    /**
     * @param array<string, mixed>|null $sent
     */
    private function filled(Found $found, Action $action, Given $given, ?array $sent): ?Filled
    {
        $form = $action->form();
        if ($form === null) {
            return $sent === null || $sent === [] ? null : throw new Refused('This action has no form.');
        }
        return $form->check($given, $this->files, $found->spot->form(), $sent ?? []);
    }

    private function data(?Filled $filled): Data
    {
        return $filled === null ? new Data([]) : new Data([...$filled->values, ...$filled->files], $filled->fields);
    }

    private function message(Done $done, Action $action, Given $given, ?Model $row, ?Filled $filled): ?string
    {
        return (
            $done->message ?? $action->message($given->with($this->data($filled))->and(
                'rows',
                $row === null ? [] : [$row],
            ))
        );
    }

    /**
     * What is said of an error, when the others go on.
     */
    private function said(\Throwable $error, Act $action): string
    {
        if ($error instanceof HttpError && $error->status < 500) {
            return $error->getMessage();
        }
        $this->tell->failed("The action \"{$action->name}\" of the panel failed", $error);
        return self::BROKE;
    }

    /**
     * @return array<string, mixed>
     */
    private function told(Done $done, ?string $message): array
    {
        $to = $done->to === null ? null : Address::ofLink($done->to);
        return [...($message === null ? [] : ['message' => $message]), ...($to === null ? [] : ['to' => $to])];
    }

    /**
     * @param list<array{key: string, title: string, message: string}> $failed
     * @return array<string, mixed>
     */
    private static function failed(array $failed): array
    {
        return $failed === [] ? [] : ['failed' => $failed];
    }

    private static function missing(Found $found): string
    {
        return 'There is no ' . mb_strtolower($found->listed()->one) . ' with this key any more.';
    }

    /**
     * @param list<string> $keys
     */
    private static function check(Found $found, array $keys): void
    {
        $count = count($keys);
        $fits = match (true) {
            $found->isOfNone() => $count === 0,
            $found->spot->at === Act::BULK => $count > 0
                && $count <= self::MOST
                && count(array_unique($keys)) === $count,
            default => $count === 1,
        };
        if (!$fits) {
            throw new Refused('This action takes ' . match (true) {
                $found->isOfNone() => 'no rows.',
                $found->spot->at === Act::BULK => 'from 1 to ' . self::MOST . ' rows, each once.',
                default => 'one row.',
            });
        }
    }
}
