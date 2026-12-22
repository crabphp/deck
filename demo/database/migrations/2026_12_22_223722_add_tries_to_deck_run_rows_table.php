<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->table('deck_run_rows', static function (Table $table) {
            // How often it was begun. The number is that of whoever does it now, so that one who comes late changes nothing.
            $table->integer('tries')->default(0);
        });
    }

    public function down(Schema $schema): void
    {
        $schema->table('deck_run_rows', static function (Table $table) {
            $table->dropColumn('tries');
        });
    }
};
