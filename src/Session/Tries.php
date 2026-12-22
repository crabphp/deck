<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Cache\Cache;
use Crab\Contracts\Clock\Clock;
use Crab\Http\HttpException;

/**
 * Limits how often signing in is tried: from one address, whatever the
 * names, and for one name, wherever from. Each try counts before it is
 * answered, so many at once are no way around it.
 *
 * The counts are in the application's cache, which its workers share.
 *
 * @internal
 */
final readonly class Tries
{
    /**
     * Tries, and in how many seconds.
     */
    private const array OF_ADDRESS = [30, 300];
    private const array OF_NAME = [10, 600];

    public function __construct(
        private Cache $cache,
        private Clock $clock,
    ) {}

    /**
     * @throws HttpException 429, when there were too many.
     */
    public function count(string $address, string $name): void
    {
        $this->one('address ' . self::network($address), ...self::OF_ADDRESS);
        $this->one('name ' . self::plain($name), ...self::OF_NAME);
    }

    /**
     * Whoever got in starts from none again. Those of the address stay, or
     * someone with an account of their own could try others' without end.
     */
    public function forget(string $name): void
    {
        [, $seconds] = self::OF_NAME;
        $this->cache->delete($this->key('name ' . self::plain($name), $seconds));
    }

    private function one(string $who, int $limit, int $seconds): void
    {
        $left = $seconds - ($this->now() % $seconds);
        if ($this->cache->increment($this->key($who, $seconds), 1, $left) <= $limit) {
            return;
        }
        $minutes = (int) ceil($left / 60);
        throw new HttpException(
            429,
            'Too many tries. Wait ' . ($minutes === 1 ? 'a minute' : "{$minutes} minutes") . ' and try again.',
            ['Retry-After' => (string) $left],
        );
    }

    /**
     * Hashed, as a cache is no place for people's names, and its keys take not every character.
     */
    private function key(string $who, int $seconds): string
    {
        return 'deck.tries.' . hash('sha256', $who) . '.' . intdiv($this->now(), $seconds);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    /**
     * One name, however it is written.
     */
    private static function plain(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * One machine is usually given a whole /64 of IPv6 addresses, and may use another for each try.
     */
    private static function network(string $address): string
    {
        $packed = str_contains($address, ':') ? @inet_pton($address) : false;
        return $packed === false || str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")
            ? $address
            : bin2hex(substr($packed, 0, 8));
    }
}
