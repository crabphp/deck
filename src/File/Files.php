<?php

declare(strict_types=1);

namespace Crab\Deck\File;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Config\Config;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Storage\Disk;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\Input\Upload;
use Crab\Deck\Person;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The files that were sent for a form and wait to be saved with it: in a
 * folder of Deck's own on the application's default disk, and in the table
 * deck_files. Each is of whoever sent it and of the field it was sent for,
 * and nobody else and no other field is given it. After an hour it is gone.
 *
 * @internal
 */
final readonly class Files
{
    private const string TABLE = 'deck_files';
    private const string FOLDER = 'deck-waiting';
    private const int WAITS = 3_600;

    /**
     * How many old ones each new one clears away.
     */
    private const int CLEARED = 20;

    private string $path;

    public function __construct(
        private Database $db,
        private Storage $storage,
        private Clock $clock,
        private Places $places,
        Config $config,
    ) {
        $this->path = rtrim((string) $config->get('deck.path'), '/');
    }

    /**
     * A disk by its name, or the application's default one.
     */
    public function disk(?string $name = null): Disk
    {
        return $name === null ? $this->storage->disk() : $this->storage->disk($name);
    }

    /**
     * Takes a file that was found to be what the field asks for.
     *
     * @param string $type What its bytes say it is.
     */
    public function take(UploadedFileInterface $file, string $type, Person $person, string $for): File
    {
        $this->clear();
        $id = bin2hex(random_bytes(16));
        $name = self::plain((string) $file->getClientFilename());
        $size = $file->getSize() ?? 0;
        $path = self::FOLDER . '/' . $id;
        // The row first, so that no file is ever there that nothing says when to clear.
        $this->db
            ->table(self::TABLE)
            ->insert([
                'token' => $id,
                'person' => $person->id,
                'used_for' => $for,
                'name' => $name,
                'type' => $type,
                'size' => $size,
                'ends_at' => $this->now() + self::WAITS,
            ]);
        $this->disk()->write($path, $file->getStream(), $type);
        return new File($id, $name, $type, $size, $this->disk(), $path, $this->storage, $this->places);
    }

    /**
     * A file this person sent, for this field when one is named; null when there is none any more.
     */
    public function find(string $id, Person $person, ?string $for = null): ?File
    {
        if (preg_match('/^[0-9a-f]{32}$/D', $id) !== 1) {
            return null;
        }
        $row = $this->db
            ->table(self::TABLE)
            ->where('token', $id)
            ->where('person', $person->id)
            ->where('ends_at', '>', $this->now())
            ->first();
        if ($row === null || $for !== null && $row['used_for'] !== $for) {
            return null;
        }
        $path = self::FOLDER . '/' . $id;
        return new File(
            $id,
            (string) $row['name'],
            (string) $row['type'],
            (int) $row['size'],
            $this->disk(),
            $path,
            $this->storage,
            $this->places,
        );
    }

    /**
     * Forgets files that are saved now.
     */
    public function done(File ...$files): void
    {
        foreach ($files as $file) {
            $this->disk()->delete(self::FOLDER . '/' . $file->id);
            $this->db->table(self::TABLE)->where('token', $file->id)->delete();
        }
    }

    /**
     * A waiting file as the browser is told of it.
     *
     * @return array<string, mixed>
     */
    public function told(File $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'size' => $file->size,
            ...(Kinds::isPicture($file->type) ? ['image' => "{$this->path}/api/file?id={$file->id}"] : []),
        ];
    }

    /**
     * Where the browser asks for a file that a row has.
     *
     * @param array<string, string> $place Which form the field is in.
     */
    public function address(array $place, Upload $upload, string $id): string
    {
        return "{$this->path}/api/file?" . http_build_query([...$place, 'field' => $upload->name, 'id' => $id]);
    }

    /**
     * Clears away the files nobody saved in time, waiting ones and copies alike, so many at most of each, and says how
     * many there were.
     */
    public function clear(int $most = self::CLEARED): int
    {
        $old = $this->db
            ->table(self::TABLE)
            ->where('ends_at', '<=', $this->now())
            ->orderBy('ends_at')
            ->limit($most)
            ->pluck('token');
        foreach ($old as $id) {
            $this->disk()->delete(self::FOLDER . '/' . $id);
            $this->db->table(self::TABLE)->where('token', $id)->delete();
        }
        return count($old) + $this->places->clear($most);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    /**
     * A file's name without what a browser may put before it, and what no name has.
     */
    private static function plain(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1f\x7f]+/', '', mb_scrub($name));
        $last = (string) preg_replace('#^.*[/\\\\]#s', '', $name);
        return $last === '' ? 'file' : mb_substr($last, 0, 200);
    }
}
