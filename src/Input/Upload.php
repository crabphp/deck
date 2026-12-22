<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Database\Field;
use Crab\Contracts\Storage\Disk;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\Call;
use Crab\Deck\File\File;
use Crab\Deck\File\Files;
use Crab\Deck\File\Kinds;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Psr\Http\Message\UploadedFileInterface;

/**
 * A file. It is kept on a disk of the application's, and its path in the property:
 *
 *     Upload::make('boxart')->images()->disk('cloud')->folder('boxarts')
 *
 * When a file has a row of its own, a class of yours keeps it. It is given
 * the File and the row it is for; one that takes `?File` is given null when
 * the file is taken away, and otherwise a file can only be replaced:
 *
 *     Upload::make('cover')
 *         ->images()
 *         ->place(function (File $file): string {
 *             $path = 'covers/' . bin2hex(random_bytes(16)) . '.' . $file->extension();
 *             $file->place($path, 'cloud');
 *             return $path;
 *         })
 *         ->store(StoreCover::class)
 *         ->current(fn (News $news): ?string => $news->coverUrl())
 *
 * place() runs before the transaction of the form, and store() in it: there
 * it calls $file->keep() and makes the row, and has what place() gave as $placed.
 *
 * In the form of an action, run() finds the File in its Data.
 */
class Upload extends Input
{
    private const int MOST = 10 * 1_048_576;

    /**
     * What the rest of a request takes, beside the file.
     */
    private const int AROUND = 65_536;

    private int $most = 0;

    public function is(): string
    {
        return 'upload';
    }

    /**
     * Pictures alone, told by their bytes, and none so large that a page could not show it.
     *
     * @param int $width The most pixels across.
     * @param int $height The most pixels down.
     */
    public function images(int $width = 10_000, int $height = 10_000): static
    {
        return $this->with('kinds', $this->option('kinds') ?? Kinds::PICTURES)->with('pixels', [$width, $height]);
    }

    /**
     * Lets people cut the picture before it is sent, and turn it: freely, or in the shape of so much by so much,
     * cut(16, 9). What the browser then sends is checked like any other file.
     */
    public function cut(?int $width = null, ?int $height = null): static
    {
        return $this->with('cut', [$width, $height]);
    }

    /**
     * The kinds it takes, as media types: kinds('application/zip', 'audio/*').
     */
    public function kinds(string ...$types): static
    {
        return $this->with('kinds', array_values($types));
    }

    /**
     * How large it may be: '12 MB', '500 KB', or a number of bytes. 10 MB, or what the server takes, when nothing is said.
     */
    public function max(string|int $size): static
    {
        return $this->with('max', $size);
    }

    /**
     * The disk it is kept on, by its name in the application's settings; the default one when nothing is said.
     */
    public function disk(string $disk): static
    {
        return $this->with('disk', $disk);
    }

    public function folder(string $folder): static
    {
        return $this->with('folder', trim($folder, '/'));
    }

    /**
     * With store(), puts a file that was sent where it is to be, before anything is written. It is given the File.
     *
     * @param \Closure|class-string $place
     */
    public function place(\Closure|string $place): static
    {
        return $this->with('place', $place);
    }

    /**
     * @param \Closure|class-string $store
     */
    public function store(\Closure|string $store): static
    {
        return $this->with('store', $store);
    }

    /**
     * With store(), the address of the file a row has now, or null when it has none.
     */
    public function current(\Closure $current): static
    {
        return $this->with('current', $current);
    }

    public function accept(mixed $sent): array
    {
        if ($sent === null || $sent === '') {
            return [];
        }
        $one = is_array($sent) && array_is_list($sent) && count($sent) <= 1;
        return $one && array_filter($sent, static fn(mixed $id): bool => !is_string($id) || strlen($id) > 100) === []
            ? $sent
            : throw new \InvalidArgumentException('takes one file');
    }

    public function send(mixed $value): array
    {
        return $value === null ? [] : $this->accept($value);
    }

    public function start(Given $given): array
    {
        return [];
    }

    public function read(Model $row): array
    {
        return [];
    }

    public function isAfter(): bool
    {
        return true;
    }

    public function mayBeBlank(): bool
    {
        return $this->column === null || $this->column->nullable || $this->column->type === Field::STRING;
    }

    /**
     * The file a row has now, as the browser is told of it; null when it has none.
     *
     * @param array<string, string> $place Which form the field is in.
     * @return array<string, mixed>|null
     */
    public function held(Model $row, Given $given, Files $files, array $place): ?array
    {
        $path = $this->pathOf($row, $given);
        if ($path === null) {
            return null;
        }
        $id = self::idOf($path);
        $name = rawurldecode(basename((string) parse_url($path, PHP_URL_PATH)));
        $picture = $this->option('pixels') !== null;
        if ($this->option('store') !== null) {
            return ['id' => $id, 'name' => $name, ...self::said(['image' => $picture ? $path : null])];
        }
        $file = $files->disk($this->option('disk'))->file($path);
        return [
            'id' => $id,
            'name' => $name,
            ...self::said([
                'size' => $file?->size,
                'image' => $picture && $file !== null ? $files->address($place, $this, $id) : null,
            ]),
        ];
    }

    /**
     * The path or address a row holds for it; null for none.
     */
    public function pathOf(Model $row, Given $given): ?string
    {
        $path = match (true) {
            $this->option('store') !== null => $this->value('current', $given->with($row)),
            $this->column === null => null,
            default => $row->{$this->name},
        };
        return $path === null || $path === '' ? null : (string) $path;
    }

    /**
     * What a file that a row has is called in a form. It says nothing of where the file is.
     */
    public static function idOf(string $path): string
    {
        return 'kept-' . substr(hash('sha256', $path), 0, 24);
    }

    /**
     * What is wrong with a file that was sent for it, worded to follow the field's name; null when it is taken.
     *
     * @return array{string|null, string} What is wrong, and the kind its bytes say.
     */
    public function refuses(UploadedFileInterface $file): array
    {
        $size = $file->getSize() ?? 0;
        if ($size > $this->most) {
            return ['is larger than ' . Words::fileSize($this->most), ''];
        }
        if ($size === 0) {
            return ['is empty', ''];
        }
        $type = Kinds::of($file->getStream());
        $kinds = $this->option('kinds');
        $fits =
            $kinds === null
            || array_any($kinds, static fn(string $kind): bool => str_ends_with($kind, '/*')
                ? str_starts_with($type, substr($kind, 0, -1))
                : $kind === $type);
        if (!$fits) {
            $wanted = $this->option('pixels') !== null
                ? 'a picture (' . self::words($kinds) . ')'
                : self::words($kinds);
            return ["must be {$wanted}, and this is {$type} inside, whatever its name says", $type];
        }
        $pixels = $this->option('pixels');
        if ($pixels === null) {
            return [null, $type];
        }
        $has = Kinds::measure($file->getStream());
        return [
            match (true) {
                $has === null => 'is a picture that cannot be read',
                $has[0] > $pixels[0],
                $has[1] > $pixels[1],
                    => "is {$has[0]} × {$has[1]} pixels, and at most {$pixels[0]} × {$pixels[1]} are taken",
                default => null,
            },
            $type,
        ];
    }

    /**
     * Puts a file where it is to be, once everything is found right and before anything is written.
     *
     * @return mixed The path that the property is to hold, or what place() gives.
     */
    public function put(File $file, Files $files, Given $given): mixed
    {
        if ($this->option('store') !== null) {
            $place = $this->option('place');
            return $place instanceof Call ? $place->with($given->with($file)) : null;
        }
        $folder = (string) $this->option('folder', '');
        $path = ($folder === '' ? '' : "{$folder}/") . bin2hex(random_bytes(16)) . '.' . $file->extension();
        $file->place($path, $this->option('disk'));
        return $path;
    }

    /**
     * Hands the file to the class of store().
     *
     * @param mixed $placed What place() gave.
     */
    public function hand(?File $file, mixed $placed, Given $given): void
    {
        $store = $this->option('store');
        if ($store instanceof Call) {
            $store->with($given->and('file', $file)->and('placed', $placed));
            $file?->mustBeKept();
        }
    }

    public function isStored(): bool
    {
        return $this->option('store') !== null;
    }

    /**
     * The disk its files are on.
     */
    public function diskOf(Files $files): Disk
    {
        return $files->disk($this->option('disk'));
    }

    /**
     * What the property holds when there is no file.
     */
    public function none(): ?string
    {
        return $this->column === null || $this->column->nullable ? null : '';
    }

    public function prepare(Place $place): static
    {
        $store = $this->option('store');
        $copy = parent::prepare($place);
        if ($store !== null) {
            // A closure was made ready with the other options, and a class is not one of those.
            $put = $this->option('place');
            $copy = $copy
                ->with('place', $put === null ? null : $this->placing($put, $place))
                ->with('store', $this->storing($store, $place))
                ->with('keeps', self::fileOf($store)?->allowsNull() === false);
        }
        $copy->most = $copy->size($place);
        return $copy;
    }

    protected function wrong(mixed $value, Checking $checking): ?string
    {
        $id = is_array($value) ? $value[0] ?? '' : '';
        $held = $checking->row === null ? null : $this->pathOf($checking->row, $checking->given);
        if ($held !== null && $id === self::idOf($held)) {
            return null;
        }
        $person = $checking->given->typed(Person::class);
        return $checking->files->find($id, $person, "{$checking->form} {$this->name}") === null
            ? 'is no longer here, as a file waits for an hour. Choose it again'
            : null;
    }

    protected function find(Place $place, Description $model): ?DescribedColumn
    {
        return $this->option('store') === null ? parent::find($place, $model) : null;
    }

    protected function describe(Given $given): array
    {
        return [
            'accept' => $this->option('kinds'),
            'image' => $this->option('pixels') !== null,
            'max' => $this->most,
            'kept' => $this->option('keeps', false) === true,
            'cut' => match ($this->option('cut')) {
                null => null,
                [null, null] => true,
                default => array_combine(['width', 'height'], $this->option('cut')),
            },
        ];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($column !== null && $column->type !== Field::STRING) {
            throw $place->mistake(
                "{$this->named()} keeps a file's path in the property, which is {$column->type} and not string.",
            );
        }
        $stored = $this->option('store') !== null;
        if ($stored && ($this->option('disk') !== null || $this->option('folder') !== null)) {
            throw $place->mistake(
                "{$this->named()} is kept by store(), which knows where; leave out disk() and folder().",
            );
        }
        if (!$stored && $this->option('place') !== null) {
            throw $place->mistake("{$this->named()} has place(), which goes with store(); say where with folder().");
        }
        if ($place->model === null && ($stored || $this->option('disk') !== null || $this->option('folder') !== null)) {
            throw $place->mistake(
                "{$this->named()} is in the form of an action, whose run() is given the file; keep it there.",
            );
        }
        if ($stored !== ($this->option('current') !== null)) {
            throw $place->mistake(
                $stored
                    ? "{$this->named()} has store(), and nothing says which file a row has already; say it with current()."
                    : "{$this->named()} has current(), which goes with store(); the property says it here.",
            );
        }
        $disk = $this->option('disk');
        if ($disk !== null) {
            try {
                $place->container->get(Storage::class)->disk($disk);
            } catch (\LogicException $error) {
                throw $place->mistake("{$this->named()}: {$error->getMessage()}");
            }
        }
        $cut = $this->option('cut');
        if ($cut !== null && $this->option('pixels') === null) {
            throw $place->mistake("{$this->named()} can be cut(), and takes other files than pictures; add images().");
        }
        if ($cut !== null && $cut !== [null, null] && min((int) $cut[0], (int) $cut[1]) < 1) {
            throw $place->mistake(
                "{$this->named()} is cut in a shape of no size; write its width by its height, cut(16, 9), or cut() for any.",
            );
        }
        foreach ($this->option('kinds', []) as $kind) {
            if (preg_match('~^[a-z0-9.+-]+/(\*|[a-z0-9.+-]+)$~D', $kind) !== 1) {
                throw $place->mistake(
                    "{$this->named()} takes \"{$kind}\", which is no media type; write it as image/png or audio/*.",
                );
            }
        }
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        return match ($option) {
            'store' => $this->storing($closure, $place),
            'place' => $this->placing($closure, $place),
            'current' => $place->giving([
                ...($place->model === null ? [] : [$place->model->model]),
                ...$place->types,
            ])->call($closure, "current() of {$this->named()}"),
            default => parent::call($option, $closure, $place),
        };
    }

    /**
     * store() is given the file by its type, though null is none: it is taken by the name its parameter has.
     */
    private function storing(\Closure|string $store, Place $place): Call
    {
        if (self::fileOf($store) === null) {
            throw $place->mistake(
                "store() of {$this->named()} takes no file; give it a parameter File \$file, or ?File \$file when it can be taken away.",
            );
        }
        $types = [...($place->model === null ? [] : [$place->model->model]), ...$place->types];
        return $place->giving($types)->call($store, "store() of {$this->named()}", ['file', 'placed']);
    }

    /**
     * place() is given the file by its type, and no row, as a new one is not there yet.
     */
    private function placing(\Closure|string $put, Place $place): Call
    {
        return $place->giving([File::class, ...$place->types])->call($put, "place() of {$this->named()}");
    }

    /**
     * The parameter that is given the file.
     */
    private static function fileOf(\Closure|string $store): ?\ReflectionParameter
    {
        if (is_string($store) && !method_exists($store, 'handle')) {
            return null;
        }
        $function = is_string($store) ? new \ReflectionMethod($store, 'handle') : new \ReflectionFunction($store);
        return array_find(
            $function->getParameters(),
            static fn(\ReflectionParameter $one): bool => (
                $one->getName() === 'file'
                && ltrim((string) $one->getType(), '?') === File::class
            ),
        );
    }

    private function size(Place $place): int
    {
        $said = $this->option('max');
        $server = $place->container->get(Config::class)->get('server.max_body');
        $server = $server === null ? null : (int) $server - self::AROUND;
        if ($said === null) {
            return min(self::MOST, $server ?? self::MOST);
        }
        $units = ['' => 1, 'B' => 1, 'KB' => 1_024, 'MB' => 1_048_576, 'GB' => 1_073_741_824];
        if (preg_match('/^(\d+(?:\.\d+)?)\s*(B|KB|MB|GB)?$/iD', (string) $said, $match) !== 1) {
            throw $place->mistake("{$this->named()} is at most \"{$said}\", which is no size; write it as '12 MB'.");
        }
        $most = (int) round((float) $match[1] * $units[strtoupper($match[2] ?? '')]);
        if ($server !== null && $most > $server) {
            throw $place->mistake(
                "{$this->named()} takes {$said}, and the server refuses a request larger than "
                . Words::fileSize($server + self::AROUND)
                . '; raise server.max_body.',
            );
        }
        return $most;
    }

    /**
     * @param list<string> $kinds
     */
    private static function words(array $kinds): string
    {
        $words = array_map(static fn(string $kind): string => str_ends_with($kind, '/*')
            ? 'any ' . substr($kind, 0, -2)
            : strtoupper((string) preg_replace('#^.*/(x-)?#', '', $kind)), $kinds);
        $last = array_pop($words);
        return $words === [] ? (string) $last : implode(', ', $words) . " or {$last}";
    }
}
