<?php

declare(strict_types=1);

namespace Crab\Deck\Commands;

use Crab\Contracts\Console\Command;
use Crab\Contracts\Console\Input;
use Crab\Contracts\Console\Output;
use Crab\Contracts\Database\Migrator;

/**
 * Writes the migrations for Deck's tables among the application's own,
 * where they can be read, changed and rolled back like any other.
 */
final readonly class Install implements Command
{
    /**
     * What each writes: the name of the migration, and its tables. They are apart, as the second came later.
     */
    private const array MIGRATIONS = [
        'create_deck_sessions_table' => <<<'PHP'
            $schema->create('deck_sessions', static function (Table $table) {
                $table->id();
                // The SHA-256 of the token in the browser's cookie; the token itself is never stored.
                $table->string('token', 64)->unique();
                // The id of the person, as text so that any kind of id fits.
                $table->string('person');
                // In seconds since 1970, which no time zone changes.
                $table->bigInteger('ends_at')->index();
            });
            PHP,
        'create_deck_work_tables' => <<<'PHP'
            // Files that were sent for a form and wait to be saved with it.
            $schema->create('deck_files', static function (Table $table) {
                $table->id();
                $table->string('token', 32)->unique();
                $table->string('person');
                // The form and the field it was checked for; no other may use it.
                $table->string('used_for');
                $table->string('name');
                $table->string('type');
                $table->bigInteger('size');
                $table->bigInteger('ends_at')->index();
            });
            // Actions that go on after their answer, and each row they are for.
            $schema->create('deck_runs', static function (Table $table) {
                $table->id();
                $table->string('token', 32)->unique();
                $table->string('person');
                $table->string('title');
                $table->text('spot');
                $table->text('sent')->nullable();
                $table->bigInteger('begun_at')->index();
            });
            $schema->create('deck_run_rows', static function (Table $table) {
                $table->id();
                $table->string('run', 32);
                $table->integer('place');
                $table->string('row_key')->nullable();
                $table->string('title');
                $table->string('state', 10);
                $table->text('message')->nullable();
                $table->unique(['run', 'place']);
            });
            PHP,
    ];

    /**
     * The tables each makes, to be dropped when it is rolled back.
     */
    private const array TABLES = [
        'create_deck_sessions_table' => ['deck_sessions'],
        'create_deck_work_tables' => ['deck_run_rows', 'deck_runs', 'deck_files'],
    ];

    private const string MIGRATION = <<<'PHP'
        <?php

        declare(strict_types=1);

        use Crab\Contracts\Database\Migration;
        use Crab\Contracts\Database\Schema;
        use Crab\Contracts\Database\Table;

        return new class implements Migration {
            public function up(Schema $schema): void
            {
        %UP%
            }

            public function down(Schema $schema): void
            {
        %DOWN%
            }
        };

        PHP;

    public function __construct(
        private Migrator $migrator,
    ) {}

    public function description(): string
    {
        return "Write the migrations for the panel's tables into your migrations\n\nRun `migrate` afterwards to create the tables. After an update of Deck, run both again: what you have already is left as it is.";
    }

    public function handle(Input $input, Output $output): int
    {
        $any = false;
        foreach (self::MIGRATIONS as $name => $up) {
            $down = implode("\n", array_map(
                static fn(string $table): string => "\$schema->drop('{$table}');",
                self::TABLES[$name],
            ));
            $text = strtr(self::MIGRATION, ['%UP%' => self::indented($up), '%DOWN%' => self::indented($down)]);
            [$file, $written] = $this->migrator->install($name, $text);
            $output->line($written ? "Created {$file}" : "Your migrations already have {$file}; nothing was written.");
            $any = $any || $written;
        }
        if ($any) {
            $output->line('Run `migrate` to create the tables.');
        }
        return 0;
    }

    private static function indented(string $code): string
    {
        return '        ' . str_replace("\n", "\n        ", $code);
    }
}
