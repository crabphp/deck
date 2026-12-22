<?php

declare(strict_types=1);

namespace Crab\Deck\File;

use Crab\Contracts\Storage\Disk;
use Crab\Contracts\Storage\Storage;
use Psr\Http\Message\StreamInterface;

/**
 * A file someone sent with a form, given to what keeps it: the classes of
 * Upload::place() and store(), and run() of an action whose form has an
 * Upload. Its kind was told by its bytes, and its name is only what the
 * sender calls it.
 *
 * It is kept in two steps, so that no file is ever left that no row names,
 * not even by a server that is killed in between:
 *
 *     $path = 'covers/' . bin2hex(random_bytes(16)) . '.' . $file->extension();
 *     $file->place($path, 'cloud');
 *     $db->transaction(function () use ($file, $path): void {
 *         $file->keep();
 *         new Cover()->save(['path' => $path]);
 *     });
 *
 * place() copies it, before the transaction. keep() says inside of it that
 * a row has the copy now. Until that is committed the copy is nobody's, and
 * goes: at once when the form or the action fails, and otherwise in an hour.
 */
final class File
{
    /**
     * How the kinds people send are written at the end of a name. Any other is "bin", as a name that came from a
     * browser is no reason to keep a "php" where a web server may run it.
     */
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        'application/pdf' => 'pdf',
        'application/zip' => 'zip',
        'application/json' => 'json',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'audio/mpeg' => 'mp3',
        'video/mp4' => 'mp4',
    ];

    /**
     * @var list<int> The notes of where it was put.
     */
    private array $placed = [];
    private bool $isKept = false;

    /**
     * @internal
     * @param string $type The media type its bytes say: "image/png".
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $type,
        public readonly int $size,
        private readonly Disk $disk,
        private readonly string $path,
        private readonly Storage $storage,
        private readonly Places $places,
    ) {}

    public function stream(): StreamInterface
    {
        return $this->disk->read($this->path);
    }

    /**
     * All of it at once, for a small one.
     */
    public function contents(): string
    {
        return $this->disk->contents($this->path);
    }

    /**
     * What its kind is written as at the end of a name: "png". Only of kinds that no web server runs.
     */
    public function extension(): string
    {
        return self::EXTENSIONS[$this->type] ?? 'bin';
    }

    /**
     * Copies it to a disk of the application's, before the transaction that makes its row.
     *
     * @param string $path One of its own, where nothing is yet.
     * @param string|null $disk By its name in the application's settings; the default one when null.
     */
    public function place(string $path, ?string $disk = null): void
    {
        $this->isKept = false;
        $this->placed[] = $this->places->note($disk, $path);
        $this->storage->disk($disk)->write($path, $this->stream(), $this->type);
    }

    /**
     * Says that a row has it, in the transaction that makes the row.
     */
    public function keep(): void
    {
        if (!$this->places->isInTransaction()) {
            throw new \LogicException(
                'keep() belongs into the transaction that makes the row of the file, on the application\'s default database: outside of one the file is nobody\'s when the row then fails.',
            );
        }
        if ($this->placed === []) {
            throw new \LogicException(
                'keep() has nothing to keep: put the file somewhere with place() first, before the transaction.',
            );
        }
        $this->settle();
    }

    /**
     * @internal
     */
    public function settle(): void
    {
        foreach ($this->placed as $id) {
            $this->places->settle($id);
        }
        $this->isKept = true;
    }

    /**
     * Refuses one that was put somewhere and not kept: it would be gone in an hour.
     *
     * @internal
     */
    public function mustBeKept(): void
    {
        if ($this->placed !== [] && !$this->isKept) {
            throw new \LogicException(
                "The file \"{$this->name}\" was put somewhere with place(), and keep() was never called for it.",
            );
        }
    }

    /**
     * Takes away what no row has, once what was to give it one has failed. What has one all the same stays, as when only
     * the answer to COMMIT was lost.
     *
     * @internal
     */
    public function undo(): void
    {
        foreach ($this->placed as $id) {
            $this->places->leave($id);
        }
    }
}
