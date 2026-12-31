<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Table\Asked;
use Crab\Http\HttpException;
use Crab\Http\Response;

/**
 * The rows of a list as a file of comma-separated values, for whoever may take them away.
 */
final readonly class ExportRows
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    public function handle(string $resource, Request $request): Response
    {
        $person = Gate::person($request);
        $described = ShowList::seen($this->panel, $this->access, $person, $resource);
        $given = Given::to($person, $this->access);
        if (!$described->table->exports($given)) {
            throw new HttpException(404, 'This list cannot be exported.');
        }
        $sent = Body::of($request, ['q', 'sort', 'filter', 'columns', 'keys']);
        $lines = $described->table->lines(
            $given,
            Asked::body($sent),
            isset($sent['columns']) ? Body::names($sent, 'columns') : null,
            isset($sent['keys']) ? Body::names($sent, 'keys') : null,
        );
        return Response::stream(self::written($lines), 'text/csv; charset=utf-8', headers: [
            'Content-Disposition' => "attachment; filename=\"{$described->name}.csv\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param iterable<list<string|int|float|null>> $lines
     * @return \Generator<int, string>
     */
    private static function written(iterable $lines): \Generator
    {
        // Without this mark some programs read letters outside of English wrongly.
        yield "\u{FEFF}";
        foreach ($lines as $line) {
            yield implode(',', array_map(self::cell(...), $line)) . "\r\n";
        }
    }

    private static function cell(string|int|float|null $value): string
    {
        if (!is_string($value)) {
            return $value === null ? '' : (string) $value;
        }
        // A program that opens the file would run what begins like this as a formula of its own.
        $text = preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'{$value}" : $value;
        return strpbrk($text, "\",\r\n") === false ? $text : '"' . str_replace('"', '""', $text) . '"';
    }
}
