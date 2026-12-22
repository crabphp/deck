<?php

declare(strict_types=1);

namespace Crab\Deck\Commands;

use Crab\Contracts\Console\Command;
use Crab\Contracts\Console\Input;
use Crab\Contracts\Console\Output;
use Crab\Deck\Action\Runs;
use Crab\Deck\File\Files;
use Crab\Deck\Session\Sessions;

/**
 * Clears away what nobody will ask for again. Deck does it as it goes too,
 * when the next file is sent or the next person signs in; this is for a
 * panel where that may be long. The application's schedule runs it each
 * hour, where it has one.
 */
final readonly class Clean implements Command
{
    private const int AT_ONCE = 100;

    public function __construct(
        private Files $files,
        private Runs $runs,
        private Sessions $sessions,
    ) {}

    public function description(): string
    {
        return "Clear away files that were sent and never saved, and sessions and queued actions that are over\n\nAn application with SchedulePlugin before DeckPlugin runs it every hour by itself.";
    }

    public function handle(Input $input, Output $output): int
    {
        $files = 0;
        do {
            $cleared = $this->files->clear(self::AT_ONCE);
            $files += $cleared;
        } while ($cleared === self::AT_ONCE);
        $output->line(sprintf(
            'Cleared %d files, %d sessions and %d queued actions.',
            $files,
            $this->sessions->clear(),
            $this->runs->clear(),
        ));
        return 0;
    }
}
