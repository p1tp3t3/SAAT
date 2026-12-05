<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Link tables are keyed by what they link, not by an extra auto-increment id that nothing refers to:
 * - profiles: user_id (one profile per user)
 * - user_program: user_id (one program per user; a program has many users)
 * - program_head_programs: user_id + program_id
 * - dismissed_notifications: user_id + notification_id
 * MySQL changes the keys in place; SQLite (the test database) cannot, so there each table is rebuilt.
 */
return new class extends Migration
{
    /** table => [its key columns, the unique index that held them] */
    private const KEYS = [
        'profiles' => [['user_id'], 'profiles_user_id_unique'],
        'user_program' => [['user_id'], 'user_program_user_id_unique'],
        'program_head_programs' => [['user_id', 'program_id'], 'program_head_programs_user_id_program_id_unique'],
        'dismissed_notifications' => [['user_id', 'notification_id'], 'dismissed_notifications_user_id_notification_id_unique'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildForSqlite(withId: false);

            return;
        }

        foreach (self::KEYS as $name => [$columns, $unique]) {
            // a program head's link keeps an index on program_id for its foreign key (the key starts with user_id)
            if ($name === 'program_head_programs' && ! Schema::hasIndex($name, ['program_id'])) {
                Schema::table($name, fn (Blueprint $table) => $table->index('program_id'));
            }

            // one statement: the foreign key on the first column always has an index to use
            DB::statement("ALTER TABLE `{$name}` DROP COLUMN `id`, ADD PRIMARY KEY ({$this->columnList($columns)}), DROP INDEX `{$unique}`");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildForSqlite(withId: true);

            return;
        }

        foreach (self::KEYS as $name => [$columns, $unique]) {
            DB::statement("ALTER TABLE `{$name}` ADD UNIQUE `{$unique}` ({$this->columnList($columns)}), DROP PRIMARY KEY, ADD `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
        }
    }

    /** @param  array<int, string>  $columns */
    private function columnList(array $columns): string
    {
        return implode(', ', array_map(fn ($column) => "`{$column}`", $columns));
    }

    private function rebuildForSqlite(bool $withId): void
    {
        $this->rebuild('profiles', function (Blueprint $table) use ($withId) {
            $withId && $table->id();
            $user = $table->foreignId('user_id');
            $withId ? $user->unique() : $user->primary();
            $user->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('suffix', 20)->nullable();
            $table->string('participant_number', 64)->nullable()->unique();
            $table->string('contact_number', 32)->nullable();
            $table->timestamps();
        });

        $this->rebuild('user_program', function (Blueprint $table) use ($withId) {
            $withId && $table->id();
            $user = $table->foreignId('user_id');
            $withId ? $user->unique() : $user->primary();
            $user->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps();
        });

        $this->rebuild('program_head_programs', function (Blueprint $table) use ($withId) {
            $withId && $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnDelete();
            $table->timestamps();
            $withId ? $table->unique(['user_id', 'program_id']) : $table->primary(['user_id', 'program_id']);
        });

        $this->rebuild('dismissed_notifications', function (Blueprint $table) use ($withId) {
            $withId && $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('notification_id', 64);
            $table->timestamps();
            $withId ? $table->unique(['user_id', 'notification_id']) : $table->primary(['user_id', 'notification_id']);
        });
    }

    /** SQLite: creates the table anew with $columns, copies the rows (the columns both have), and replaces the old one. */
    private function rebuild(string $name, Closure $columns): void
    {
        $temporary = "{$name}_rebuilt";
        Schema::dropIfExists($temporary);
        Schema::create($temporary, $columns);

        $shared = array_values(array_intersect(Schema::getColumnListing($name), Schema::getColumnListing($temporary)));
        $list = implode(', ', array_map(fn ($column) => DB::getQueryGrammar()->wrap($column), $shared));
        DB::statement('INSERT INTO '.DB::getQueryGrammar()->wrapTable($temporary)." ({$list}) SELECT {$list} FROM ".DB::getQueryGrammar()->wrapTable($name));

        Schema::disableForeignKeyConstraints();
        Schema::drop($name);
        Schema::rename($temporary, $name);
        Schema::enableForeignKeyConstraints();
    }
};
