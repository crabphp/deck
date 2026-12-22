<?php

declare(strict_types=1);

namespace Demo\Actions;

use Crab\Contracts\Database\Database;
use Crab\Contracts\Storage\Storage;
use Crab\Deck\File\File;
use Demo\Models\Cover;
use Demo\Models\Post;

/**
 * Keeps the cover of a piece of news, which has a row of its own.
 */
final readonly class StoreCover
{
    public function __construct(
        private Database $db,
        private Storage $storage,
    ) {}

    public function handle(?File $file, Post $post): void
    {
        $disk = $this->storage->disk('public');
        $old = Cover::query()->where('post_id', $post->id)->first();
        if ($old !== null) {
            $old->delete();
            // Not before all of the form is saved: if it is not, the old one is still the cover.
            $this->db->current()->afterCommit(static fn() => $disk->delete($old->path));
        }
        if ($file === null) {
            return;
        }
        $path = "covers/{$post->id}-" . bin2hex(random_bytes(6)) . '.' . $file->extension();
        $file->keep($disk, $path);
        new Cover()->save(['post_id' => $post->id, 'path' => $path, 'name' => $file->name, 'size' => $file->size]);
    }

    public function urlOf(Post $post): ?string
    {
        $cover = Cover::query()->where('post_id', $post->id)->first();
        return $cover === null ? null : $this->storage->disk('public')->url($cover->path);
    }
}
