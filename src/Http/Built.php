<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

/**
 * The interface as it was built, in resources/dist. Its files are listed
 * once, and only a file on the list is ever read, so an address can name
 * nothing else on the disk.
 *
 * @internal
 */
final class Built
{
    private const array TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'woff2' => 'font/woff2',
    ];

    private readonly string $root;
    private ?string $page = null;

    /**
     * @var array<string, string>|null Each file's content type, by its name.
     */
    private ?array $files = null;

    public function __construct()
    {
        $this->root = dirname(__DIR__, 2) . '/resources/dist';
    }

    /**
     * The page every screen starts from.
     */
    public function page(): string
    {
        return $this->page ??= (string) file_get_contents($this->root . '/index.html');
    }

    /**
     * A file and its content type, or null when there is none of this name.
     *
     * @return array{string, string}|null
     */
    public function file(string $name): ?array
    {
        if ($this->files === null) {
            $files = [];
            foreach (scandir($this->root . '/assets') ?: [] as $file) {
                $type = self::TYPES[pathinfo($file, PATHINFO_EXTENSION)] ?? null;
                if ($type !== null) {
                    $files[$file] = $type;
                }
            }
            $this->files = $files;
        }
        $type = $this->files[$name] ?? null;
        return $type === null ? null : [$this->root . '/assets/' . $name, $type];
    }
}
