<?php

declare(strict_types=1);

namespace Crab\Deck\File;

use Psr\Http\Message\StreamInterface;

/**
 * What a file is, by its bytes. The name it came with and what the browser says of it are never asked.
 *
 * @internal
 */
final class Kinds
{
    /**
     * The pictures browsers show. A drawing in SVG is none of them: it may hold a script.
     */
    public const array PICTURES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    private const int READ = 65_536;

    public static function of(StreamInterface $stream): string
    {
        static $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $type = $finfo->buffer(self::head($stream));
        return is_string($type) ? $type : 'application/octet-stream';
    }

    public static function isPicture(string $type): bool
    {
        return in_array($type, self::PICTURES, true);
    }

    /**
     * Width and height of a picture, read from its head and without unpacking it; null when it has none.
     *
     * @return array{int, int}|null
     */
    public static function measure(StreamInterface $stream): ?array
    {
        // A photo may have much before its size: a small picture of itself, where it was taken.
        $size = @getimagesizefromstring(self::head($stream, self::READ * 16));
        return $size === false || $size[0] < 1 || $size[1] < 1 ? null : [$size[0], $size[1]];
    }

    private static function head(StreamInterface $stream, int $bytes = self::READ): string
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $head = '';
        while (strlen($head) < $bytes && !$stream->eof()) {
            $chunk = $stream->read($bytes - strlen($head));
            if ($chunk === '') {
                break;
            }
            $head .= $chunk;
        }
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        return $head;
    }
}
