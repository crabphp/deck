<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->table('deck_sessions', static function (Table $table) {
            // The SHA-256 of what ends the session when it changes, such as the hash of the person's password.
            $table->string('stamp', 64)->nullable();
        });
    }

    public function down(Schema $schema): void
    {
        $schema->table('deck_sessions', static function (Table $table) {
            $table->dropColumn('stamp');
        });
    }
};
