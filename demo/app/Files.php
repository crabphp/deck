<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Storage\FileNotFound;
use Crab\Contracts\Storage\InvalidPath;
use Crab\Contracts\Storage\Storage;
use Crab\Http\HttpException;
use Crab\Http\Response;
use Demo\Models\Game;

/**
 * The files anyone may see, and a game to download, which is a few words about it.
 */
final readonly class Files
{
    private const array TYPES = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'avif' => 'image/avif',
    ];

    public function __construct(
        private Storage $storage,
    ) {}

    public function show(string $path): Response
    {
        $type = self::TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        try {
            $stream = $this->storage->disk('public')->read($path);
        } catch (FileNotFound|InvalidPath) {
            throw new HttpException(404, 'There is no such file.');
        }
        return new Response(200, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff'], $stream);
    }

    public function game(int $id): Response
    {
        $game = Game::findOrFail($id);
        return Response::text("{$game->title}, {$game->system->label()}\n{$game->sha1}\n", headers: [
            'Content-Disposition' => "attachment; filename=\"game-{$id}.txt\"",
        ]);
    }
}
