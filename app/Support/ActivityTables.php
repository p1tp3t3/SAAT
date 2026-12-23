<?php

namespace App\Support;

use App\Models\Activity;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the activity tables of an existing database to their current form, keeping its data (php artisan migrate:adopt-clean):
 *
 *   activities            an activity: its activity number, title and organizer   (was activity_series)
 *   activity_schedules    each time it is held                                     (was activities)
 *   activity_days         the days of a schedule                                   (was activity_schedules)
 *
 * Every step looks at what the database has, so it can be run again (also after one that was interrupted).
 */
class ActivityTables
{
    /** The migrations as they were named before the tables were renamed. */
    public const OLD_MIGRATIONS = [
        '2026_11_26_000009_create_activity_series_table',
        '2026_11_26_000011_create_activity_program_table',
        '2026_11_26_000012_create_activity_schedules_table',
        '2026_12_08_000001_create_activity_schedule_program_table',
        '2026_12_08_000002_create_activity_schedule_year_level_table',
        '2026_12_09_000001_create_activity_year_level_table',
    ];

    /** The tables, with the migration that creates each. */
    private const MIGRATIONS = [
        'activities' => '2026_11_26_000010_create_activities_table',
        'activity_schedules' => '2026_11_26_000011_create_activity_schedules_table',
        'activity_days' => '2026_11_26_000012_create_activity_days_table',
        'activity_schedule_program' => '2026_11_26_000012_create_activity_schedule_program_table',
        'activity_day_program' => '2026_12_08_000001_create_activity_day_program_table',
        'activity_day_year_level' => '2026_12_08_000002_create_activity_day_year_level_table',
        'activity_schedule_year_level' => '2026_12_09_000001_create_activity_schedule_year_level_table',
    ];

    /** [table, column, the table it refers to] */
    private const FOREIGN_KEYS = [
        ['activities', 'organizer_id', 'users'],
        ['activity_schedules', 'activity_id', 'activities'],
        ['activity_days', 'activity_schedule_id', 'activity_schedules'],
        ['activity_schedule_program', 'activity_schedule_id', 'activity_schedules'],
        ['activity_schedule_program', 'program_id', 'program'],
        ['activity_schedule_year_level', 'activity_schedule_id', 'activity_schedules'],
        ['activity_day_program', 'activity_day_id', 'activity_days'],
        ['activity_day_program', 'program_id', 'program'],
        ['activity_day_year_level', 'activity_day_id', 'activity_days'],
        ['attendances', 'activity_schedule_id', 'activity_schedules'],
    ];

    private const ATTENDANCE_UNIQUE = 'attendances_schedule_user_session_unique';

    /** The old names become the new ones. Before migrate, which then creates the tables that are still missing. */
    public static function rename(Command $command): void
    {
        $renamed = false;

        // the days first: their old name is the schedules' new one
        if (Schema::hasTable('activity_schedules') && Schema::hasColumn('activity_schedules', 'starts_at')) {
            Schema::rename('activity_schedules', 'activity_days');
            $renamed = true;
        }
        self::renameColumn('activity_days', 'activity_id', 'activity_schedule_id');

        // (only the schedules have a program_scope)
        if (! Schema::hasTable('activity_schedules') && Schema::hasTable('activities') && Schema::hasColumn('activities', 'program_scope')) {
            self::renameSubject('Activity', 'ActivitySchedule');
            Schema::rename('activities', 'activity_schedules');
        }
        self::renameColumn('activity_schedules', 'series_id', 'activity_id');

        if (Schema::hasTable('activity_series') && ! Schema::hasTable('activities')) {
            Schema::rename('activity_series', 'activities');
        }
        self::renameSubject('ActivitySeries', 'Activity');
        // (it was called the reference number)
        if (Schema::hasTable('activities') && Schema::hasColumn('activities', 'reference_no')) {
            self::renameColumn('activities', 'reference_no', 'activity_number');
            $command->info('The reference number of the activities is now their activity number.');
        }

        // the programs and year levels: the days' first, for the same reason
        if (! Schema::hasTable('activity_day_program') && Schema::hasTable('activity_schedule_program') && ! Schema::hasColumn('activity_schedule_program', 'created_at')) {
            Schema::rename('activity_schedule_program', 'activity_day_program');
        }
        if (! Schema::hasTable('activity_schedule_program') && Schema::hasTable('activity_program')) {
            Schema::rename('activity_program', 'activity_schedule_program');
        }
        if (! Schema::hasTable('activity_day_year_level') && Schema::hasTable('activity_schedule_year_level')) {
            Schema::rename('activity_schedule_year_level', 'activity_day_year_level');
        }
        if (! Schema::hasTable('activity_schedule_year_level') && Schema::hasTable('activity_year_level')) {
            Schema::rename('activity_year_level', 'activity_schedule_year_level');
        }
        self::renameColumn('activity_day_program', 'activity_schedule_id', 'activity_day_id');
        self::renameColumn('activity_day_year_level', 'activity_schedule_id', 'activity_day_id');
        self::renameColumn('activity_schedule_program', 'activity_id', 'activity_schedule_id');
        self::renameColumn('activity_schedule_year_level', 'activity_id', 'activity_schedule_id');
        self::renameColumn('attendances', 'activity_id', 'activity_schedule_id');

        self::renameKeys();

        // what the database has is recorded under the new names, and only that (migrate creates the rest)
        DB::transaction(function () {
            $recorded = DB::table('migrations')->pluck('migration');
            foreach (self::MIGRATIONS as $table => $migration) {
                if (! Schema::hasTable($table)) {
                    DB::table('migrations')->where('migration', $migration)->delete();
                } elseif (! $recorded->contains($migration)) {
                    DB::table('migrations')->insert(['migration' => $migration, 'batch' => 1]);
                }
            }
            DB::table('migrations')->whereIn('migration', self::OLD_MIGRATIONS)->delete();
        });

        if ($renamed) {
            $command->info('The activity tables were renamed: activities, activity_schedules and activity_days.');
        }
    }

    /** The columns and data of the current form, for a database that does not have them yet. After migrate. */
    public static function update(Command $command): void
    {
        if (! Schema::hasTable('activity_schedules') || ! Schema::hasTable('activity_days')) {
            return;
        }

        // a day can have its own students (with activity_day_program and activity_day_year_level)
        if (! Schema::hasColumn('activity_days', 'program_scope') && ! Schema::hasColumn('activity_days', 'own_audience')) {
            Schema::table('activity_days', fn ($table) => $table->string('program_scope', 16)->nullable()->after('reminded_at'));
            $command->info('The days of an activity can now have their own students.');
        }
        // how long before its start registration (Time In) opens, for each day and time slot (it was one for all of them)
        if (! Schema::hasColumn('activity_days', 'registration_minutes')) {
            Schema::table('activity_days', fn ($table) => $table->unsignedTinyInteger('registration_minutes')->default(30)->after('ends_at'));
            $command->info('Each day and time slot of an activity now has its own registration time (15 or 30 minutes before the start).');
        }
        if (Schema::hasColumn('activity_schedules', 'registration_minutes')) {
            DB::table('activity_schedules')->where('registration_minutes', '!=', 30)->get(['id', 'registration_minutes'])
                ->each(fn ($schedule) => DB::table('activity_days')->where('activity_schedule_id', $schedule->id)->update(['registration_minutes' => $schedule->registration_minutes]));
            Schema::table('activity_schedules', fn ($table) => $table->dropColumn('registration_minutes'));
        }
        // a date can have several time slots (sessions), each with its own attendance
        if (! Schema::hasColumn('activity_days', 'session')) {
            Schema::table('activity_days', fn ($table) => $table->unsignedTinyInteger('session')->default(1)->after('date'));
            $command->info('The days of an activity can now have several time slots.');
        }
        if (! Schema::hasColumn('attendances', 'session') && ! Schema::hasColumn('attendances', 'activity_day_id')) {
            Schema::table('attendances', fn ($table) => $table->unsignedTinyInteger('session')->default(1)->after('attendance_date'));
            $command->info('The attendances now record which time slot of the day they are for.');
        }

        self::addActivities($command);
        self::oneSlotIndexes();
        self::addForeignKeys();
    }

    /** Each schedule belongs to an activity, which has the activity number, title, organizer and archived date. */
    private static function addActivities(Command $command): void
    {
        if (! Schema::hasColumn('activity_schedules', 'activity_id')) {
            Schema::table('activity_schedules', function ($table) {
                $table->unsignedBigInteger('activity_id')->nullable()->after('id');
                $table->unsignedSmallInteger('sequence')->default(1)->after('activity_id');
            });
        }
        $added = DB::table('activity_schedules')->whereNull('activity_id')->orderBy('created_at')->orderBy('id')->get()->each(fn ($row) => DB::transaction(function () use ($row) {
            $activity = DB::table('activities')->insertGetId([
                'activity_number' => $row->reference_no ?? Activity::nextActivityNumber(Carbon::parse($row->created_at ?? now())),
                'title' => $row->title,
                'organizer_id' => $row->organizer_id,
                'archived_at' => $row->archived_at ?? null,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
            DB::table('activity_schedules')->where('id', $row->id)->update(['activity_id' => $activity]);
        }))->count();
        if (! Schema::hasIndex('activity_schedules', ['activity_id', 'sequence'], 'unique')) {
            Schema::table('activity_schedules', function ($table) {
                $table->unsignedBigInteger('activity_id')->nullable(false)->change();
                $table->unique(['activity_id', 'sequence']);
            });
        }
        // each schedule has its own title (the ones so far: "Schedule 1", see ActivitySchedule::scheduleTitle)
        if (! Schema::hasColumn('activity_schedules', 'schedule_title')) {
            Schema::table('activity_schedules', fn ($table) => $table->string('schedule_title')->nullable()->after('sequence'));
            $command->info('Each schedule of an activity can now have its own title.');
        }
        // the year levels: one row each
        if (Schema::hasColumn('activity_schedules', 'year_levels')) {
            DB::transaction(fn () => DB::table('activity_schedules')->whereNotNull('year_levels')->get(['id', 'year_levels'])->each(
                fn ($row) => DB::table('activity_schedule_year_level')->insertOrIgnore(array_map(
                    fn ($level) => ['activity_schedule_id' => $row->id, 'year_level' => (int) $level],
                    array_values(array_unique((array) json_decode($row->year_levels, true))),
                )),
            ));
            Schema::table('activity_schedules', fn ($table) => $table->dropColumn('year_levels'));
            $command->info('The year levels of the activities have their own table.');
        }
        // (kept in activities now; their indexes go with them)
        foreach (Schema::getForeignKeys('activity_schedules') as $key) {
            if ($key['columns'] === ['organizer_id']) {
                Schema::table('activity_schedules', fn ($table) => $table->dropForeign($key['name']));
            }
        }
        foreach (['reference_no', 'archived_at', 'organizer_id', 'title'] as $column) {
            if (Schema::hasColumn('activity_schedules', $column)) {
                Schema::table('activity_schedules', fn ($table) => $table->dropColumn($column));
            }
        }
        if ($added > 0) {
            $command->info("{$added} activities can now be held again: each is its first schedule.");
        }
    }

    /** One row per time slot (the new unique index is made before the old one, a row per day, goes: the foreign keys need one). */
    private static function oneSlotIndexes(): void
    {
        foreach ([
            'activity_days' => ['activity_schedule_id', 'date', 'session'],
            'attendances' => ['activity_schedule_id', 'user_id', 'attendance_date', 'session'],
        ] as $name => $columns) {
            // (attendances refer to their day now: NormalizedTables)
            if (! Schema::hasColumn($name, 'session')) {
                continue;
            }
            if (! Schema::hasIndex($name, $columns, 'unique')) {
                Schema::table($name, fn ($table) => $table->unique($columns, $name === 'attendances' ? self::ATTENDANCE_UNIQUE : null));
            }
            foreach (Schema::getIndexes($name) as $index) {
                if ($index['unique'] && $index['columns'] === array_slice($columns, 0, -1)) {
                    Schema::table($name, fn ($table) => $table->dropUnique($index['name']));
                }
            }
        }
    }

    private static function renameColumn(string $table, string $from, string $to): void
    {
        if (Schema::hasTable($table) && Schema::hasColumn($table, $from) && ! Schema::hasColumn($table, $to)) {
            Schema::table($table, fn ($blueprint) => $blueprint->renameColumn($from, $to));
        }
    }

    /** What the activity logs call the record they are about (the name of its model). */
    private static function renameSubject(string $from, string $to): void
    {
        if (Schema::hasTable('activity_logs')) {
            DB::table('activity_logs')->where('subject_type', $from)->update(['subject_type' => $to]);
        }
    }

    /**
     * The indexes get the names of their table and columns: each is made again, then the old one goes (MariaDB before 10.5 cannot
     * rename one). The foreign keys with an old name go, with their index: addForeignKeys makes them again.
     */
    private static function renameKeys(): void
    {
        $tables = array_filter([...array_keys(self::MIGRATIONS), 'attendances'], fn (string $table) => Schema::hasTable($table));

        foreach ($tables as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['name'] !== $table.'_'.implode('_', $key['columns']).'_foreign') {
                    Schema::table($table, fn ($blueprint) => $blueprint->dropForeign($key['name']));
                }
            }
        }
        foreach ($tables as $table) {
            $indexes = collect(Schema::getIndexes($table));
            foreach ($indexes->where('primary', false) as $index) {
                $ofForeignKey = str_ends_with($index['name'], '_foreign');
                $name = $index['name'] === 'attendances_activity_user_session_unique'
                    ? self::ATTENDANCE_UNIQUE
                    : $table.'_'.implode('_', $index['columns']).'_'.($index['unique'] ? 'unique' : ($ofForeignKey ? 'foreign' : 'index'));
                if (in_array($index['name'], [$name, self::ATTENDANCE_UNIQUE], true)) {
                    continue;
                }
                if (! $ofForeignKey && ! $indexes->contains('name', $name)) {
                    Schema::table($table, fn ($blueprint) => $index['unique'] ? $blueprint->unique($index['columns'], $name) : $blueprint->index($index['columns'], $name));
                }
                Schema::table($table, fn ($blueprint) => $blueprint->dropIndex($index['name']));
            }
        }
    }

    private static function addForeignKeys(): void
    {
        foreach (self::FOREIGN_KEYS as [$table, $column, $on]) {
            if (Schema::hasColumn($table, $column) && ! collect(Schema::getForeignKeys($table))->contains(fn (array $key) => $key['columns'] === [$column])) {
                Schema::table($table, fn ($blueprint) => $blueprint->foreign($column)->references('id')->on($on)->cascadeOnDelete());
            }
        }
    }
}
