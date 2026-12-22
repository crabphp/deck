<?php

declare(strict_types=1);

namespace Crab\Deck\File;

use Crab\Contracts\Database\Connection;
use Crab\Contracts\Storage\Disk;
use Psr\Http\Message\StreamInterface;

/**
 * A file someone sent with a form, given to what keeps it: the class of
 * Upload::store(), and run() of an action whose form has an Upload. Its kind
 * was told by its bytes, and its name is only what the sender calls it.
 *
 *     public function handle(File $file, News $news): void
 *     {
 *         $path = "covers/{$news->id}.{$file->extension()}";
 *         $file->keep($this->disk, $path);
 *         ...
 *     }
 *
 * keep() copies it, and takes the copy away again when what follows fails,
 * so that no file is left that no row knows of. Inside a transaction that is
 * when the transaction is undone, and never when it is not known whether it
 * was, as when the answer to COMMIT is lost: a row may have the file by then.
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
     * @var list<array{Disk, string}> What was kept outside a transaction, to be taken away when it was for nothing.
     */
    private array $kept = [];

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
        private readonly ?Connection $db = null,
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
     * Copies it to a disk of the application's.
     */
    public function keep(Disk $disk, string $path): void
    {
        if ($disk->exists($path)) {
            throw new \LogicException(
                "There is a file at {$path} already. Keep the new one under a name of its own, and take the old one away once the row is saved, or nothing is left of either when that fails.",
            );
        }
        if ($this->isInTransaction()) {
            $this->db?->afterRollback(static fn() => $disk->delete($path));
        } else {
            $this->kept[] = [$disk, $path];
        }
        $disk->write($path, $this->stream(), $this->type);
    }

    private function isInTransaction(): bool
    {
        // Outside of one there is no commit to wait for, and it runs at once.
        $waits = $this->db !== null;
        $this->db?->afterCommit(static function () use (&$waits): void {
            $waits = false;
        });
        return $waits;
    }

    /**
     * Takes away what was kept outside a transaction, as it is for nothing.
     *
     * @internal
     */
    public function undo(): void
    {
        foreach ($this->kept as [$disk, $path]) {
            $disk->delete($path);
        }
        $this->kept = [];
    }
}
