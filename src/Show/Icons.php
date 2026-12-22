<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

/**
 * Hugeicons' free set, by the names Hugeicons gives them: "user-group",
 * "game-controller-01". They are in one file, in the order of their names,
 * and only the lines of those that are asked for are read, each once a worker.
 *
 * @internal
 */
final class Icons
{
    /**
     * What Deck itself shows: that something is so or not, and whether a number rose or fell.
     */
    public const string YES = 'tick-02';
    public const string NO = 'cancel-01';
    public const string MORE = 'arrow-up-02';
    public const string LESS = 'arrow-down-02';

    private const string FILE = __DIR__ . '/../../resources/icons/hugeicons.tsv';

    /**
     * What a line has after the name: the paths that are drawn, that are filled, and that are filled by the even-odd rule.
     */
    private const array PARTS = ['line', 'fill', 'odd'];
    private const int OFFERED = 5;

    /**
     * @var array<string, array<string, string>>
     */
    private array $drawings = [];

    /**
     * @var resource|null
     */
    private mixed $file = null;

    /**
     * An icon as path data on a square of 24.
     *
     * @return array<string, string>
     * @throws \LogicException for a name that is no icon's, with the closest there are.
     */
    public function drawing(string $name): array
    {
        return $this->drawings[$name] ??= $this->read($name) ?? throw new \LogicException(
            "\"{$name}\" is no icon of Hugeicons' free set. The closest are "
            . implode(', ', $this->closest($name))
            . '; all are at https://hugeicons.com/icons.',
        );
    }

    /**
     * An answer with the drawings of the icons in it that the panel's own answer did not have, as only a closure knew them.
     *
     * @param array<string, mixed> $answer
     * @param \ArrayObject<string, true> $known
     * @return array<string, mixed>
     */
    public function with(array $answer, \ArrayObject $known): array
    {
        $more = [];
        array_walk_recursive($answer, function (mixed $value, string|int $key) use (&$more, $known): void {
            if (($key === 'icon' || $key === 'mark') && is_string($value) && !isset($known[$value])) {
                $more[$value] ??= $this->drawing($value);
            }
        });
        return $more === [] ? $answer : [...$answer, 'icons' => $more];
    }

    /**
     * Finds the line of a name by halves, so that the file is never read whole.
     *
     * @return array<string, string>|null
     */
    private function read(string $name): ?array
    {
        if (preg_match('/^[a-z0-9-]{1,80}$/D', $name) !== 1) {
            return null;
        }
        $file = $this->file ??= $this->open();
        [$from, $to] = [0, (int) (fstat($file)['size'] ?? 0)];
        // $from is where a line begins, and $to where one does or the file ends.
        while ($from < $to) {
            $middle = intdiv($from + $to, 2);
            fseek($file, $middle);
            // The rest of the line that is in the middle; the next one begins after it.
            $start = $middle === $from ? $from : $middle + strlen((string) fgets($file));
            if ($start >= $to) {
                $start = $from;
            }
            fseek($file, $start);
            $line = (string) fgets($file);
            $parts = explode("\t", rtrim($line, "\n"));
            $order = strcmp($name, $parts[0]);
            if ($order === 0) {
                return $this->parts($parts);
            }
            if ($order > 0) {
                $from = $start + strlen($line);
            } elseif ($start === $from) {
                return null;
            } else {
                $to = $start;
            }
        }
        return null;
    }

    /**
     * @param list<string> $parts
     * @return array<string, string>|null
     */
    private function parts(array $parts): ?array
    {
        if (str_starts_with($parts[1] ?? '', '>')) {
            return $this->read(substr($parts[1], 1));
        }
        $drawing = [];
        foreach (self::PARTS as $index => $part) {
            if (($parts[$index + 1] ?? '') === '') {
                continue;
            }

            $drawing[$part] = $parts[$index + 1];
        }
        return $drawing;
    }

    /**
     * The names most like one that is none: those that share most of its words, and then those with the fewest letters
     * that differ.
     *
     * @return list<string>
     */
    private function closest(string $name): array
    {
        $name = strtolower(mb_strcut((string) preg_replace('/[^A-Za-z0-9]+|(?<=[a-z])(?=[A-Z])/', '-', $name), 0, 80));
        $words = array_filter(explode('-', $name), static fn(string $word): bool => strlen($word) > 1);
        $file = $this->file ??= $this->open();
        rewind($file);
        $far = [];
        while (($line = fgets($file)) !== false) {
            $one = substr($line, 0, (int) strpos($line, "\t"));
            $shared = count(array_intersect($words, explode('-', $one)));
            $far[$one] = levenshtein($name, $one) - (4 * $shared);
        }
        asort($far);
        return array_slice(array_keys($far), 0, self::OFFERED);
    }

    /**
     * @return resource
     */
    private function open(): mixed
    {
        return (
            fopen(self::FILE, 'r')
            ?: throw new \LogicException('Deck\'s icons are not where they should be: ' . self::FILE)
        );
    }
}
