<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // How often games were opened: on each day by system, and in each hour of a week.
        $schema->create('plays', static function (Table $table) {
            $table->id();
            $table->string('day', 10)->index();
            $table->string('system', 20);
            $table->integer('number');
        });
        $schema->create('play_hours', static function (Table $table) {
            $table->id();
            $table->integer('weekday');
            $table->integer('hour');
            $table->integer('number');
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop('play_hours');
        $schema->drop('plays');
    }
};
