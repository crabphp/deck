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
