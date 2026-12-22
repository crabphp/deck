<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Queue\Queue;
use Crab\Deck\Block;
use Crab\Deck\Call;
use Crab\Deck\Form\Form;
use Crab\Deck\Given;
use Crab\Deck\Input\Upload;
use Crab\Deck\Place;
use Crab\Validation\Data;

/**
 * Something that is done on the server:
 *
 *     Action::make('ban')
 *         ->danger()
 *         ->confirm('Ban this player?', 'They are signed out everywhere.')
 *         ->schema(TextInput::make('reason')->help('Shown when they sign in.'))
 *         ->visible(fn (Player $player): bool => $player->banned_at === null)
 *         ->run(BanPlayer::class)
 *         ->done('Player banned')
 *
 * run() takes a closure, or a class with handle(). It is given the row, the
 * form's values as Data, the person, and any service, each by its type. For
 * several rows it is called once for each, or once for all when it asks for
 * them as `array $rows`. What it gives back is a Done, or the words to say, or nothing.
 * It throws a Failed for what could not be done.
 *
 * Whether the person may, and what visible() and enabled() say, is asked of
 * each row again when it runs, as much may have happened since it was shown.
 */
class Action extends Act
{
    /**
     * Said for several rows in one dialog, before it is known which.
     */
    private const array ONCE = ['label', 'confirm', 'text', 'fill', 'schema'];

    /**
     * @var list<Block>
     */
    private array $blocks = [];
    protected ?Form $form = null;

    /**
     * Asks before it is done.
     *
     * @param string|\Closure $title The question; "Ban?", of the label, when empty.
     * @param string|\Closure|null $text What will happen.
     * @param string|null $button What the button says that does it; the label when null.
     */
    public function confirm(
        string|\Closure $title = '',
        string|\Closure|null $text = null,
        ?string $button = null,
    ): static {
        return $this->with('confirm', $title)->with('text', $text)->with('button', $button);
    }

    /**
     * What is filled in before it is done: inputs and layouts, as in a form.
     */
    public function schema(Block ...$blocks): static
    {
        $copy = clone $this;
        $copy->blocks = array_values($blocks);
        return $copy;
    }

    /**
     * What its form starts with, by the fields' names. The closure is given the row, where there is one.
     *
     * @param array<string, mixed>|\Closure $values
     */
    public function fill(array|\Closure $values): static
    {
        return $this->with('fill', $values);
    }

    /**
     * @param \Closure|class-string $run
     */
    public function run(\Closure|string $run): static
    {
        return $this->with('run', $run);
    }

    /**
     * What is said when it is done. The closure is given what run() is.
     */
    public function done(string|\Closure $message): static
    {
        return $this->with('done', $message);
    }

    /**
     * Does it later, by the application's queue, one job for each row, while
     * the panel shows how far it is. It is for what takes long.
     *
     * A row that fails is left for a person to try again, as it may be half done. What does no harm when it is done
     * twice, such as asking a service elsewhere, may say so: with `tries: 3` a row that fails for a reason that may pass
     * is tried up to three times. A Failed is an answer, and is never tried again.
     *
     * @param int $tries How often each row may be begun, from 1 to 10.
     */
    public function queued(bool $queued = true, int $tries = 1): static
    {
        return $this->with('queued', $queued)->with('tries', $tries);
    }

    /**
     * @internal
     */
    public function tries(): int
    {
        return (int) $this->option('tries', 1);
    }

    public function isQueued(): bool
    {
        return $this->option('queued', false) === true;
    }

    /**
     * Whether it is called once for all the rows, and not once for each.
     *
     * @internal
     */
    public function takesAll(): bool
    {
        $run = $this->option('run');
        return $run instanceof Call && $run->asks('rows');
    }

    /**
     * Whether run() was called.
     *
     * @internal
     */
    public function runs(): bool
    {
        return $this->option('run') !== null;
    }

    public function form(): ?Form
    {
        return $this->form;
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $run = $copy->option('run');
        if (is_string($run)) {
            $copy = $copy->with('run', $copy->running($run, $place));
        }
        $run = $copy->option('run');
        if ($run instanceof Call && $copy->model !== null && $run->asks('rows') && $run->takes($copy->model)) {
            throw $place->mistake("run() of {$this->named()} takes one row and all of them; take one or the other.");
        }
        $copy->form = $copy->described($place, $this->blocks);
        if ($this->option('queued', false) === true) {
            $copy->checkQueue($place);
        }
        return $copy;
    }

    /**
     * What its form starts with.
     *
     * @internal
     * @return array<string, mixed>
     */
    public function filled(Given $given): array
    {
        return (array) $this->value('fill', $given, []);
    }

    /**
     * The dialog it opens: what it asks, and the button that does it.
     *
     * @internal
     * @return array<string, mixed>
     */
    public function dialog(Given $given): array
    {
        return [
            ...($this->question($given) ?? ['title' => $this->title($given), 'button' => $this->title($given)]),
            ...self::said(['color' => $this->option('color')?->value]),
        ];
    }

    /**
     * Does it.
     *
     * @internal
     * @param Given $given With the row, or with all as "rows", and with the form's values as Data.
     */
    public function perform(Given $given, ?Doing $doing): Done
    {
        $run = $this->option('run');
        $answer = match (true) {
            $run instanceof Call => $run->with($given),
            $doing !== null => $this->performed($given, $doing),
            default => throw new \LogicException("{$this->named()} was run where there are no rows."),
        };
        return match (true) {
            $answer instanceof Done => $answer,
            is_string($answer) => Done::saying($answer),
            $answer === null,
            is_bool($answer),
            is_object($answer),
            is_array($answer),
            is_numeric($answer),
                => new Done(),
        };
    }

    /**
     * What is said for it, or null when done() says nothing.
     *
     * @internal
     */
    public function message(Given $given): ?string
    {
        $message = $this->value('done', $given);
        return $message === null || $message === '' ? null : (string) $message;
    }

    /**
     * What is said of several.
     *
     * @internal
     */
    public function counted(string $label, int $done, int $of, string $what): string
    {
        return $done === $of ? "{$label}: done for {$done} {$what}." : "{$label}: done for {$done} of {$of} {$what}.";
    }

    protected function describe(Given $given): array
    {
        $needsRow = $this->at === self::ROW && ($this->dependsOnRow('confirm') || $this->dependsOnRow('text'));
        return [
            'confirm' => $this->form !== null || $needsRow ? null : $this->question($given),
            'form' => $this->form !== null || $needsRow,
            'queued' => $this->isQueued(),
        ];
    }

    /**
     * What it does when run() says nothing. A class of Deck's own knows; any other must say.
     */
    protected function performed(Given $given, Doing $doing): Done|string|null
    {
        throw new \LogicException("{$this->named()} was run and does nothing.");
    }

    protected function check(Place $place): void
    {
        if ($this->option('run') === null && static::class === self::class) {
            throw $place->mistake(
                "{$this->named()} does nothing; say what with run(), or lead somewhere with a LinkAction.",
            );
        }
    }

    /**
     * The form, prepared for where the action stands.
     *
     * @param list<Block> $blocks
     */
    protected function described(Place $place, array $blocks): ?Form
    {
        if ($blocks === []) {
            if ($this->option('fill') !== null) {
                throw $place->mistake("{$this->named()} has fill() and no schema() to fill.");
            }
            return null;
        }
        $types = $place->once !== null && $this->at === self::BULK ? $place->once : $place->types;
        return new Form()
            ->schema(...$blocks)
            ->prepare($place->in("{$place->in}, {$this->named()}")->form($types, null));
    }

    protected function once(): array
    {
        // On a row the words may be about it; for several there is one dialog.
        return $this->at === self::ROW ? parent::once() : self::ONCE;
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        return $option === 'run' || $option === 'done'
            ? $this->running($closure, $place, $option)
            : parent::call($option, $closure, $place);
    }

    private function running(\Closure|string $do, Place $place, string $option = 'run'): Call
    {
        return $place->giving([...$place->types, Data::class])->call(
            $do,
            "{$option}() of {$this->named()}",
            $this->model === null ? [] : ['rows'],
        );
    }

    /**
     * What is asked, when confirm() was called.
     *
     * @return array<string, mixed>|null
     */
    private function question(Given $given): ?array
    {
        if ($this->option('confirm') === null) {
            return null;
        }
        $title = (string) $this->value('confirm', $given);
        $text = $this->value('text', $given);
        $label = $this->title($given);
        return [
            'title' => $title === '' ? "{$label}?" : $title,
            ...self::said(['text' => $text === null || $text === '' ? null : (string) $text]),
            'button' => $this->option('button') ?? $label,
        ];
    }

    private function checkQueue(Place $place): void
    {
        if ($this->tries() < 1 || $this->tries() > RunLater::MOST) {
            throw $place->mistake(
                "{$this->named()} is queued() with {$this->tries()} tries; there are from 1 to " . RunLater::MOST . '.',
            );
        }
        if (!$place->container->has(Queue::class)) {
            throw $place->mistake(
                "{$this->named()} is queued(), and the application has no queue: add QueuePlugin to it, and run `php cua queue:install` and `php cua migrate`.",
            );
        }
        if ($this->takesAll()) {
            throw $place->mistake(
                "{$this->named()} is queued(), which does each row in a job of its own, and its run() takes all \$rows at once; take one row.",
            );
        }
        foreach ($this->form?->fields() ?? [] as $input) {
            if ($input instanceof Upload) {
                throw $place->mistake(
                    "{$this->named()} is queued(), and a file does not wait for a queue; do it at once.",
                );
            }
        }
    }
}
