<?php

declare(strict_types=1);

namespace Crab\Deck\Commands;

use Crab\Contracts\Console\Command;
use Crab\Contracts\Console\Input;
use Crab\Contracts\Console\Output;
use Crab\Contracts\Database\Migrator;

/**
 * Writes the migration for the table of sessions among the application's
 * own, where it can be read, changed and rolled back like any other.
 */
final readonly class Install implements Command
{
    private const string NAME = 'create_deck_sessions_table';
    private const string MIGRATION = <<<'PHP'
        <?php

        declare(strict_types=1);

        use Crab\Contracts\Database\Migration;
        use Crab\Contracts\Database\Schema;
        use Crab\Contracts\Database\Table;

        return new class implements Migration {
            public function up(Schema $schema): void
            {
                $schema->create('deck_sessions', static function (Table $table) {
                    $table->id();
                    // The SHA-256 of the token in the browser's cookie; the token itself is never stored.
                    $table->string('token', 64)->unique();
                    // The id of the person, as text so that any kind of id fits.
                    $table->string('person');
                    // In seconds since 1970, which no time zone changes.
                    $table->bigInteger('ends_at')->index();
                });
            }

            public function down(Schema $schema): void
            {
                $schema->drop('deck_sessions');
            }
        };

        PHP;

    public function __construct(
        private Migrator $migrator,
    ) {}

    public function description(): string
    {
        return "Write the migration for the panel's sessions into your migrations\n\nRun `migrate` afterwards to create the table.";
    }

    public function handle(Input $input, Output $output): int
    {
        [$file, $written] = $this->migrator->install(self::NAME, self::MIGRATION);
        if (!$written) {
            $output->line("Your migrations already have {$file}; nothing was written.");
            return 0;
        }
        $output->line("Created {$file}");
        $output->line('Run `migrate` to create the table.');
        return 0;
    }
}
