<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Config\Config;
use Crab\Contracts\Http\Request;
use Crab\Http\Response;

/**
 * The page every screen starts from. It holds nothing of the application but
 * its name: the interface asks for the rest, and is told to sign in when it may not.
 */
final readonly class ShowApp
{
    private const array THEMES = ['auto', 'light', 'dark'];

    private string $path;
    private string $name;

    /**
     * @var list<string>
     */
    private array $images;

    public function __construct(
        private Built $built,
        Config $config,
    ) {
        $this->path = rtrim((string) $config->get('deck.path'), '/');
        $this->images = array_values((array) $config->get('deck.images'));
        $this->name = (string) ($config->get('deck.name') ?? $config->get('app.name'));
    }

    public function handle(Request $request): Response
    {
        // Only the script of this page has the page's number, so nothing else runs, be it from this same origin.
        $nonce = base64_encode(random_bytes(16));
        $theme = $request->cookie('deck_theme');
        $page = strtr($this->built->page(), [
            '%DECK_PATH%' => htmlspecialchars($this->path . '/', ENT_QUOTES),
            '%DECK_NAME%' => htmlspecialchars($this->name, ENT_QUOTES),
            '%DECK_NONCE%' => $nonce,
            // Known before the page is drawn, so that it is never drawn in the other theme first.
            '%DECK_THEME%' => in_array($theme, self::THEMES, true) ? $theme : 'auto',
        ]);
        return Response::html($page, headers: [
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => implode('; ', [
                "default-src 'none'",
                "script-src 'nonce-{$nonce}'",
                "style-src 'self'",
                "font-src 'self'",
                implode(' ', ["img-src 'self' data:", ...$this->images]),
                "connect-src 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
        ]);
    }
}
