<?php

declare(strict_types=1);

namespace Crab\Deck\Commands;

use Crab\Contracts\Console\Command;
use Crab\Contracts\Console\Input;
use Crab\Contracts\Console\Output;
use Crab\Deck\Panel;
use Crab\Deck\Protocol\Protocol;

/**
 * The panel is described and checked before any command runs, so reaching
 * this one says it is sound. Where Deck itself is worked on, it also writes
 * the interface's types.
 */
final readonly class Check implements Command
{
    public function __construct(
        private Panel $panel,
    ) {}

    public function description(): string
    {
        return <<<'TEXT'
            Check the panel's resources and pages
            In Deck's own repository it also writes ui/src/protocol.ts, the interface's types, from the PHP.
            Options:
              --verify    Write nothing, and fail when the types are not what the PHP says
            TEXT;
    }

    public function handle(Input $input, Output $output): int
    {
        foreach ($this->panel->lines() as $line) {
            $output->line($line);
        }
        $sources = dirname(__DIR__, 2) . '/ui/src';
        if (!is_dir($sources)) {
            return 0;
        }
        $file = $sources . '/protocol.ts';
        $types = Protocol::typescript();
        if (is_file($file) && file_get_contents($file) === $types) {
            $output->line('ui/src/protocol.ts is what the PHP says.');
            return 0;
        }
        if ($input->flag('verify')) {
            $output->error('ui/src/protocol.ts is not what the PHP says; run composer protocol, and commit it.');
            return 1;
        }
        if (file_put_contents($file, $types) !== strlen($types)) {
            throw new \RuntimeException("Could not write {$file}.");
        }
        $output->line('Wrote ui/src/protocol.ts.');
        return 0;
    }
}
