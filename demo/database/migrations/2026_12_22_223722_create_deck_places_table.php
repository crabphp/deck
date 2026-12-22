<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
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
    }

    public function down(Schema $schema): void
    {
        $schema->drop('deck_places');
    }
};
