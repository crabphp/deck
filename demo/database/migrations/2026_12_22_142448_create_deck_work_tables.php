<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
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
    }

    public function down(Schema $schema): void
    {
        $schema->drop('deck_run_rows');
        $schema->drop('deck_runs');
        $schema->drop('deck_files');
    }
};
