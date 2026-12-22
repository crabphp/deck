<?php

declare(strict_types=1);

namespace Crab\Deck\File;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Database\Query;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\Tell;

/**
 * Where files are put that no row names yet, in the table deck_places. Each
 * is noted before the file is there, and the transaction that makes its row
 * takes the note away. So whatever happens between the two, a server that is
 * killed and an answer to COMMIT that is lost among it, the note says whether
 * the file is anyone's: with it still there none can be, and the file goes.
 *
 * @internal
 */
final readonly class Places
{
    private const string TABLE = 'deck_places';

    /**
     * Seconds in which a file that was put somewhere must have its row.
     */
    private const int WAITS = 3_600;

    public function __construct(
        private Database $db,
        private Storage $storage,
        private Clock $clock,
        private Tell $tell,
    ) {}

    /**
     * Notes a place, before anything is put there.
     *
     * @param string|null $disk By its name; the default one when null.
     */
    public function note(?string $disk, string $path): int
    {
        if ($this->isInTransaction()) {
            throw new \LogicException(
                "place() puts a file at {$path} inside a transaction, and what is undone with it cannot say afterwards that the file is to go. Call it before the transaction: for store() that is what place() of the Upload is for.",
            );
        }
        if ($this->storage->disk($disk)->exists($path)) {
            throw new \LogicException(
                "There is a file at {$path} already. Put the new one under a name of its own, and take the old one away once the row is saved, or nothing is left of either when that fails.",
            );
        }
        return (int) $this->db
            ->table(self::TABLE)
            ->insert([
                'disk' => $disk,
                'path' => $path,
                'is_left' => false,
                'ends_at' => $this->now() + self::WAITS,
            ]);
    }

    /**
     * Takes a note away, as a row has the file now.
     */
    public function settle(int $id): void
    {
        if ($this->row($id)->where('is_left', false)->delete() !== 1) {
            throw new \RuntimeException('It took so long to save the file that it has been taken away again.');
        }
    }

    /**
     * Takes away the file of a note that is still there. While a transaction may still give the file a row, this waits
     * for its end. It never fails: what it could not do is tried again later.
     */
    public function leave(int $id): void
    {
        try {
            $row = $this->row($id)->first();
            if (
                $row === null
                || !(bool) $row['is_left']
                && $this->row($id)->where('is_left', false)->update([
                    'is_left' => true,
                ]) !== 1
            ) {
                return;
            }
            // From here on no row can have it.
            $this->row($id)->update(['ends_at' => $this->now() + self::WAITS]);
            $this->storage->disk($row['disk'] === null ? null : (string) $row['disk'])->delete((string) $row['path']);
            $this->row($id)->delete();
        } catch (\Throwable $error) {
            $this->tell->failed('Taking away a file that was not saved failed, and is tried again', $error);
        }
    }

    /**
     * Takes away the files that nobody gave a row in time, so many at most, and says how many there were.
     */
    public function clear(int $most): int
    {
        $old = $this->db
            ->table(self::TABLE)
            ->where('ends_at', '<=', $this->now())
            ->orderBy('ends_at')
            ->limit($most)
            ->pluck('id');
        foreach ($old as $id) {
            $this->leave((int) $id);
        }
        return count($old);
    }

    public function isInTransaction(): bool
    {
        // Outside of one there is no commit to wait for, and it runs at once.
        $waits = true;
        $this->db
            ->current()
            ->afterCommit(static function () use (&$waits): void {
                $waits = false;
            });
        return $waits;
    }

    private function row(int $id): Query
    {
        return $this->db->current()->table(self::TABLE)->where('id', $id);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
