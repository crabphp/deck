<?php

declare(strict_types=1);

namespace Demo\Actions;

use Crab\Contracts\Database\Database;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\File\File;
use Demo\Models\Cover;
use Demo\Models\Post;

/**
 * Keeps the cover of a piece of news, which has a row of its own. place() has put the file where it is to be.
 */
final readonly class StoreCover
{
    public function __construct(
        private Database $db,
        private Storage $storage,
    ) {}

    public function handle(?File $file, ?string $placed, Post $post): void
    {
        $disk = $this->storage->disk('public');
        $old = Cover::query()->where('post_id', $post->id)->first();
        if ($old !== null) {
            $old->delete();
            // Not before all of the form is saved: if it is not, the old one is still the cover.
            $this->db->current()->afterCommit(static fn() => $disk->delete($old->path));
        }
        if ($file === null || $placed === null) {
            return;
        }
        $file->keep();
        new Cover()->save(['post_id' => $post->id, 'path' => $placed, 'name' => $file->name, 'size' => $file->size]);
    }

    public static function place(File $file): string
    {
        $path = 'covers/' . bin2hex(random_bytes(16)) . '.' . $file->extension();
        $file->place($path, 'public');
        return $path;
    }

    public function urlOf(Post $post): ?string
    {
        $cover = Cover::query()->where('post_id', $post->id)->first();
        return $cover === null ? null : $this->storage->disk('public')->url($cover->path);
    }
}
