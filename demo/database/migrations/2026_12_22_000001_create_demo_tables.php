<?php

declare(strict_types=1);

use Crab\Contracts\Database\Migration;
use Crab\Contracts\Database\Schema;
use Crab\Contracts\Database\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->create('players', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable()->index();
            $table->string('name')->index();
            $table->string('email')->unique();
            $table->string('plan', 20)->index();
            $table->string('avatar')->nullable();
            $table->boolean('is_verified');
            $table->text('bio')->nullable();
            $table->string('website')->nullable();
            $table->json('settings');
            $table->string('token', 64);
            $table->foreignId('favourite_id')->nullable();
            $table->dateTime('seen_at')->nullable()->index();
            $table->dateTime('banned_at')->nullable();
            $table->string('ban_reason')->nullable();
        });
        $schema->create('games', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable()->index();
            $table->foreignId('player_id')->index();
            $table->string('title')->index();
            $table->string('system', 20)->index();
            $table->string('sha1', 40);
            $table->bigInteger('size');
            $table->dateTime('played_at')->nullable();
            $table->string('boxart')->nullable();
        });
        $schema->create('saves', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable();
            $table->foreignId('game_id')->index();
            $table->foreignId('player_id')->index();
            $table->string('note')->nullable();
            $table->integer('slot');
            $table->string('kind', 20);
            $table->boolean('is_favourite');
            $table->json('state');
            $table->string('path');
        });
        $schema->create('tickets', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable()->index();
            $table->foreignId('player_id')->index();
            $table->string('subject');
            $table->text('body');
            $table->integer('priority');
            $table->boolean('is_open')->index();
        });
        $schema->create('news', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('kind', 20);
            $table->string('section', 20);
            $table->text('summary')->nullable();
            $table->text('body')->nullable();
            $table->string('author')->nullable();
            $table->boolean('is_published');
            $table->dateTime('published_at')->nullable();
        });
        $schema->create('covers', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable();
            $table->foreignId('post_id')->unique();
            $table->string('path');
            $table->string('name');
            $table->integer('size');
        });
        $schema->create('replies', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable();
            $table->foreignId('ticket_id')->index();
            $table->string('staff');
            $table->text('body');
        });
        $schema->create('catalogue', static function (Table $table) {
            $table->id();
            $table->dateTime('created_at')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('system', 20);
            $table->text('about')->nullable();
            $table->string('boxart')->nullable();
            $table->foreignId('player_id')->nullable();
        });
        $schema->create('releases', static function (Table $table) {
            $table->id();
            $table->foreignId('entry_id')->index();
            $table->string('version', 40);
            $table->string('sha1', 40)->unique();
            $table->dateTime('released_on')->nullable();
        });
        $schema->create('tags', static function (Table $table) {
            $table->id();
            $table->string('name');
        });
        $schema->create('entry_tag', static function (Table $table) {
            $table->foreignId('entry_id');
            $table->foreignId('tag_id');
            $table->primary(['entry_id', 'tag_id']);
        });
    }

    public function down(Schema $schema): void
    {
        foreach ([
            'entry_tag',
            'tags',
            'releases',
            'catalogue',
            'replies',
            'covers',
            'news',
            'tickets',
            'saves',
            'games',
            'players',
        ] as $table) {
            $schema->drop($table);
        }
    }
};
