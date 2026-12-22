<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Factory;
use Crab\Http\HttpException;
use Crab\Http\Response;

/**
 * A script, style or font of the interface. Its name has a hash of what is
 * in it, so a browser may keep it for good.
 */
final readonly class ShowAsset
{
    public function __construct(
        private Built $built,
        private Factory $factory,
    ) {}

    public function handle(string $file): Response
    {
        [$path, $type] = $this->built->file($file) ?? throw new HttpException(404, 'There is no such file.');
        return new Response(
            200,
            [
                'Content-Type' => $type,
                'Content-Length' => (string) filesize($path),
                'Cache-Control' => 'public, max-age=31536000, immutable',
                'X-Content-Type-Options' => 'nosniff',
            ],
            $this->factory->createStreamFromFile($path),
        );
    }
}
