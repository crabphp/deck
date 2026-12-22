<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Cache\Cache;
use Crab\Deck\Person;
use Crab\Deck\Refused;
use Crab\Engine\Async\Async;
use Crab\Engine\EventLoop;
use Crab\Http\HttpException;

/**
 * Does what is sent twice once: a button pressed twice, or a request sent
 * again when its answer was lost. The browser names each thing it means to
 * have done, and what was done under a name is answered again and not done
 * again. What failed was not done, and may be tried under the same name.
 *
 * The names are in the application's cache, which its workers share. Where a
 * new release starts in a folder of its own it must share it too, with a
 * cache in the database or a folder outside of the release.
 *
 * @internal
 */
final readonly class Once
{
    /**
     * Seconds an answer is kept, and a name whose worker died before it had one.
     */
    private const int KEPT = 3_600;

    /**
     * Seconds the second waits for the first.
     */
    private const float WAITS = 25.0;

    public function __construct(
        private Cache $cache,
    ) {}

    /**
     * @param mixed $name What the browser calls it.
     * @param array<mixed> $what What is asked, which the same name may not be used for again when it differs.
     * @param \Closure(): array<string, mixed> $do
     * @param \Closure(): bool $sees Whether they may still see what it was done to, asked before the answer is given again:
     *     it may name a row that is not theirs to see any more. It throws when they may not even see the page.
     * @return array<string, mixed>
     */
    public function do(Person $person, mixed $name, array $what, \Closure $do, \Closure $sees): array
    {
        if (!is_string($name) || preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $name) !== 1) {
            throw new Refused('Nothing says which pressing of the button this is.');
        }
        $key = 'deck.once.' . hash('sha256', "{$person->id} {$name}");
        $asked = hash('sha256', serialize($what));
        $until = hrtime(true) + (self::WAITS * 1e9);
        while (!$this->cache->add($key, [$asked, null], self::KEPT)) {
            $first = $this->cache->get($key);
            if (!is_array($first)) {
                // It failed just now, so this one may try.
                continue;
            }
            if ($first[0] !== $asked) {
                throw new Refused('This was sent before with something else in it.');
            }
            if (is_array($first[1])) {
                return $sees() ? $first[1] : ['message' => 'This was done before.'];
            }
            if (hrtime(true) > $until) {
                throw new HttpException(409, 'This is being done already, and takes long. Look again in a while.');
            }
            Async::sleep(EventLoop::current(), 0.05);
        }
        try {
            $answer = $do();
        } catch (\Throwable $error) {
            $this->cache->delete($key);
            throw $error;
        }
        $this->cache->set($key, [$asked, $answer], self::KEPT);
        return $answer;
    }
}
