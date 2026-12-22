<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\Refused;

/**
 * Which form or action is meant, as the browser sends it back: see
 * Protocol::PLACE. Only its form is checked here; whether there is such a
 * one for this person is asked of what is described.
 *
 * @internal
 */
final readonly class Spot
{
    private const array NAMES = ['resource', 'key', 'action', 'at', 'owner', 'part'];
    private const array PLACES = [Act::ROW, Act::BULK, Act::HEADER, Act::PAGE];

    /**
     * @param string|null $key The row it is about.
     * @param string|null $owner In a list inside a row's page, that row's key.
     * @param string|null $part The list's id.
     */
    public function __construct(
        public string $resource,
        public ?string $key = null,
        public ?string $action = null,
        public ?string $at = null,
        public ?string $owner = null,
        public ?string $part = null,
    ) {}

    /**
     * @param array<array-key, mixed> $sent
     */
    public static function of(array $sent): self
    {
        $of = [];
        foreach (self::NAMES as $name) {
            $value = $sent[$name] ?? null;
            if ($value !== null && (!is_string($value) || !mb_check_encoding($value, 'UTF-8'))) {
                throw new Refused("\"{$name}\" takes one text.");
            }
            $of[$name] = $value;
        }
        if ($of['resource'] === null) {
            throw new Refused('Nothing says which resource is meant.');
        }
        if (
            ($of['action'] === null) !== ($of['at'] === null)
            || $of['at'] !== null && !in_array($of['at'], self::PLACES, true)
        ) {
            throw new Refused('An action is named with where it stands: "row", "bulk", "header" or "page".');
        }
        if (
            ($of['owner'] === null) !== ($of['part'] === null)
            || $of['part'] !== null && in_array($of['at'], [null, Act::PAGE], true)
        ) {
            throw new Refused('A list inside a page is named by the key of its row and its own id.');
        }
        return new self(...$of);
    }

    /**
     * What is left of what was sent.
     *
     * @param array<array-key, mixed> $sent
     * @return array<array-key, mixed>
     */
    public static function rest(array $sent): array
    {
        return array_diff_key($sent, array_flip(self::NAMES));
    }

    public function about(?string $key): self
    {
        return new self($this->resource, $key, $this->action, $this->at, $this->owner, $this->part);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn(?string $value): bool => $value !== null);
    }

    /**
     * Which form it is, whatever the row: a file that was sent for it is for no other.
     */
    public function form(): string
    {
        return implode(' ', [$this->resource, $this->action ?? '-', $this->at ?? '-', $this->part ?? '-']);
    }
}
