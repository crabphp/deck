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
     * What each writes: the name of the migration, and its tables. They are apart, as each came later than the one before.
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
        'add_stamp_to_deck_sessions_table' => <<<'PHP'
            $schema->table('deck_sessions', static function (Table $table) {
                // The SHA-256 of what ends the session when it changes, such as the hash of the person's password.
                $table->string('stamp', 64)->nullable();
            });
            PHP,
        'create_deck_places_table' => <<<'PHP'
            // Copies of files that no row names yet. What makes the row takes the note away; what is left goes.
            $schema->create('deck_places', static function (Table $table) {
                $table->id();
                // By its name in the storage settings; the default one when null.
                $table->string('disk')->nullable();
                $table->string('path', 1024);
                // Whether it is being taken away, and no row can have it any more.
                $table->boolean('is_left')->default(false);
                $table->bigInteger('ends_at')->index();
            });
            PHP,
        'add_tries_to_deck_run_rows_table' => <<<'PHP'
            $schema->table('deck_run_rows', static function (Table $table) {
                // How often it was begun. The number is that of whoever does it now, so that one who comes late changes nothing.
                $table->integer('tries')->default(0);
            });
            PHP,
    ];

    /**
     * What takes each back.
     */
    private const array BACK = [
        'create_deck_sessions_table' => <<<'PHP'
            $schema->drop('deck_sessions');
            PHP,
        'create_deck_work_tables' => <<<'PHP'
            $schema->drop('deck_run_rows');
            $schema->drop('deck_runs');
            $schema->drop('deck_files');
            PHP,
        'add_stamp_to_deck_sessions_table' => <<<'PHP'
            $schema->table('deck_sessions', static function (Table $table) {
                $table->dropColumn('stamp');
            });
            PHP,
        'create_deck_places_table' => <<<'PHP'
            $schema->drop('deck_places');
            PHP,
        'add_tries_to_deck_run_rows_table' => <<<'PHP'
            $schema->table('deck_run_rows', static function (Table $table) {
                $table->dropColumn('tries');
            });
            PHP,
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
            $text = strtr(self::MIGRATION, [
                '%UP%' => self::indented($up),
                '%DOWN%' => self::indented(self::BACK[$name]),
            ]);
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
