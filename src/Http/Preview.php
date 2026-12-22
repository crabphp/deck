<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Refused;
use Crab\Deck\Show\Markdown;

/**
 * Markdown as it will look.
 */
final readonly class Preview
{
    /**
     * Bytes. A worker that writes a longer one keeps others waiting.
     */
    private const int LONGEST = 100_000;

    public function __construct(
        private Markdown $markdown,
    ) {}

    /**
     * @return array{html: string}
     */
    public function handle(Request $request): array
    {
        $text = Body::of($request, ['text'])['text'] ?? null;
        if (!is_string($text)) {
            throw new Refused('"text" takes the text to look at.');
        }
        if (strlen($text) > self::LONGEST) {
            throw new Refused('This is too long to look at here.');
        }
        return ['html' => $this->markdown->html($text)];
    }
}
