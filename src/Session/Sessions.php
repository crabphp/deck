<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Config\Config;
use Crab\Contracts\Database\Database;
use Crab\Contracts\Http\Request;
use Crab\Http\Cookie;

/**
 * Who is signed in, in the table deck_sessions: the hash of a random token,
 * the person's id and the hash of their stamp, and when it ends. The token itself is only in the
 * browser's cookie, so whoever reads the table can sign in as nobody.
 *
 * @internal
 */
final readonly class Sessions
{
    private const string TABLE = 'deck_sessions';

    /**
     * How often a session in use has its end moved, in seconds, so that not every request writes.
     */
    private const int MOVED_EVERY = 300;

    /**
     * The longest a browser keeps a cookie, in seconds: 400 days.
     */
    private const int KEPT = 34_560_000;

    private int $lasts;
    private bool $stays;
    private string $path;
    private bool $https;

    public function __construct(
        private Database $db,
        private Clock $clock,
        Config $config,
    ) {
        $this->lasts = (int) $config->get('deck.session');
        $this->stays = (bool) $config->get('deck.stays');
        $path = rtrim((string) $config->get('deck.path'), '/');
        $this->path = $path === '' ? '/' : $path;
        $this->https = str_starts_with(strtolower((string) $config->get('app.url')), 'https://');
    }

    /**
     * A new session, with a token that was never used before.
     */
    public function begin(Request $request, string $person, #[\SensitiveParameter] ?string $stamp = null): Cookie
    {
        $now = $this->now();
        // Whoever signs in again ends what they had here, and nobody else will clear those that have ended.
        $this->end($request);
        $this->asked(fn(): int => $this->db->table(self::TABLE)->where('ends_at', '<=', $now)->delete());
        $token = bin2hex(random_bytes(32));
        $this->asked(fn() => $this->db
            ->table(self::TABLE)
            ->insert([
                'token' => self::hash($token),
                'person' => $person,
                'stamp' => $stamp === null ? null : self::hash($stamp),
                'ends_at' => $now + $this->lasts,
            ]));
        return $this->cookie($request, $token);
    }

    /**
     * Forgets the sessions that have ended, and says how many there were.
     */
    public function clear(): int
    {
        return $this->asked(fn(): int => $this->db->table(self::TABLE)->where('ends_at', '<=', $this->now())->delete());
    }

    /**
     * The session the request is of, or null: the id of its person, and the hash of the stamp they had.
     *
     * @return array{person: string, stamp: string|null}|null
     */
    public function of(Request $request): ?array
    {
        $token = $this->token($request);
        if ($token === null) {
            return null;
        }
        $now = $this->now();
        $session = $this->asked(
            fn(): ?array => $this->db
                ->table(self::TABLE)
                ->where('token', self::hash($token))
                ->where('ends_at', '>', $now)
                ->first(),
        );
        if ($session === null) {
            return null;
        }
        $found = [
            'person' => (string) $session['person'],
            'stamp' => $session['stamp'] === null ? null : (string) $session['stamp'],
        ];
        // What a page asks again by itself is no sign that anyone is there.
        if ($request->getHeaderLine('Deck-Again') === '1') {
            return $found;
        }
        $ends = $now + $this->lasts;
        if (($ends - (int) $session['ends_at']) >= min(self::MOVED_EVERY, intdiv($this->lasts, 2))) {
            $this->db->table(self::TABLE)->where('token', self::hash($token))->update(['ends_at' => $ends]);
        }
        return $found;
    }

    /**
     * Whether a session began with this stamp. One from before there were stamps did not.
     *
     * @param array{person: string, stamp: string|null} $session
     */
    public static function isStamped(array $session, #[\SensitiveParameter] ?string $stamp): bool
    {
        return $stamp === null
            ? $session['stamp'] === null
            : $session['stamp'] !== null && hash_equals($session['stamp'], self::hash($stamp));
    }

    public function end(Request $request): void
    {
        $token = $this->token($request);
        if ($token !== null) {
            $this->asked(fn(): int => $this->db->table(self::TABLE)->where('token', self::hash($token))->delete());
        }
    }

    /**
     * What has the browser forget its token.
     */
    public function forgotten(Request $request): Cookie
    {
        return $this->cookie($request, '');
    }

    /**
     * It has no age, so a browser that is closed forgets it, unless deck.stays
     * has it kept; when it ends is the server's to say either way. It is not
     * sent with anything another site starts.
     */
    private function cookie(Request $request, #[\SensitiveParameter] string $token): Cookie
    {
        $https = $this->isHttps($request);
        return new Cookie(
            $this->name($request),
            $token,
            match (true) {
                $token === '' => 0,
                $this->stays => self::KEPT,
                default => null,
            },
            // "__Host-" asks for the root: the cookie is then of this host alone, and no other of its domain can set it.
            $https ? '/' : $this->path,
            secure: $https,
            sameSite: 'Strict',
        );
    }

    private function token(Request $request): ?string
    {
        $token = $request->cookie($this->name($request));
        return $token !== null && preg_match('/^[0-9a-f]{64}$/D', $token) === 1 ? $token : null;
    }

    private function name(Request $request): string
    {
        return $this->isHttps($request) ? '__Host-deck' : 'deck_session';
    }

    /**
     * Behind a proxy the request itself is plain HTTP, and app.url says how the panel is reached.
     */
    private function isHttps(Request $request): bool
    {
        return $this->https || $request->getUri()->getScheme() === 'https';
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The first question of a request, which says what is missing when the table is.
     */
    private function asked(\Closure $ask): mixed
    {
        try {
            return $ask();
        } catch (\RuntimeException $error) {
            if (
                preg_match(
                    '/no such table|doesn\'t exist|unknown column|no such column|has no column/i',
                    $error->getMessage(),
                ) !== 1
            ) {
                throw $error;
            }
            throw new \LogicException(
                'Deck keeps who is signed in in the table '
                . self::TABLE
                . ', which is not there or is of an older Deck: run `php cua deck:install`, then `php cua migrate`.',
                previous: $error,
            );
        }
    }
}
