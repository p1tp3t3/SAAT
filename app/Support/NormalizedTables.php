<?php

namespace App\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings an existing database to the normalized form, keeping its data (php artisan migrate:adopt-clean, after ActivityTables):
 *
 *   roles.display_name             removed: it was the role's name again
 *   report_filters.school_year_id  only for a whole school year: a semester's is its own
 *   program_scope                  removed: an activity is for specific programs when it has some (activity_schedule_program);
 *                                  a day keeps whether it has its own students (activity_days.own_audience)
 *   attendance_marks               the Time In and Time Out of each attendance (were columns of attendances)
 *   activity_day_id                the day an attendance (or a request) is for, a foreign key (was its activity, date and session)
 *   program.has_sections           added: a program can be divided into sections (program_sections)
 *   enrollments.program_section_id added: a student's section in the semester
 *
 * Every step looks at what the database has, so it can be run again.
 */
class NormalizedTables
{
    /** The columns of attendances that are now in attendance_marks: [column => [type, column of attendance_marks]]. */
    private const MARK_COLUMNS = [
        'check_in_time' => ['in', 'marked_at'],
        'face_photo' => ['in', 'face_photo'],
        'agreed_at' => ['in', 'agreed_at'],
        'check_out_time' => ['out', 'marked_at'],
        'face_photo_out' => ['out', 'face_photo'],
        'agreed_out_at' => ['out', 'agreed_at'],
    ];

    public static function update(Command $command): void
    {
        self::roles($command);
        self::reportFilters($command);
        self::programScopes($command);
        self::programSections($command);
        self::attendanceMarks($command);
        foreach (['attendances' => 'attendance records', 'attendance_requests' => 'attendance requests'] as $table => $name) {
            self::activityDays($command, $table, $name);
        }
    }

    /**
     * Sectioning can be turned on per program (program.has_sections; the sections are in program_sections), and a
     * student's enrollment has their section (enrollments.program_section_id).
     */
    private static function programSections(Command $command): void
    {
        if (Schema::hasTable('program') && ! Schema::hasColumn('program', 'has_sections')) {
            Schema::table('program', fn ($table) => $table->boolean('has_sections')->default(false)->after('abbreviation'));
            $command->info('Programs can now be divided into sections (program.has_sections).');
        }
        // (an old database brought to the clean migrations has them recorded, so the table is made here)
        if (Schema::hasTable('program') && ! Schema::hasTable('program_sections')) {
            (require database_path('migrations/2026_11_26_000008_1_create_program_sections_table.php'))->up();
            $command->info('The program_sections table was made.');
        }
        if (Schema::hasTable('program_sections') && ! Schema::hasColumn('program_sections', 'archived_at')) {
            Schema::table('program_sections', fn ($table) => $table->timestamp('archived_at')->nullable()->after('name'));
            $command->info('A section with students or activities can now be archived (program_sections.archived_at).');
        }
        if (Schema::hasTable('enrollments') && ! Schema::hasColumn('enrollments', 'program_section_id')) {
            Schema::table('enrollments', fn ($table) => $table->foreignId('program_section_id')->nullable()->after('year_level')->constrained('program_sections')->restrictOnDelete());
            $command->info("A student's enrollment now has their section (enrollments.program_section_id).");
        }
    }

    private static function roles(Command $command): void
    {
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'display_name')) {
            Schema::table('roles', fn ($table) => $table->dropColumn('display_name'));
            $command->info('The roles are shown by their name (display_name was removed).');
        }
    }

    private static function reportFilters(Command $command): void
    {
        if (! Schema::hasTable('report_filters')) {
            return;
        }
        $changed = DB::table('report_filters')->whereNotNull('semester_id')->whereNotNull('school_year_id')->update(['school_year_id' => null]);
        if ($changed) {
            $command->info("{$changed} saved report filter(s) of a semester now take the school year from the semester.");
        }
    }

    private static function programScopes(Command $command): void
    {
        if (Schema::hasTable('activity_schedules') && Schema::hasColumn('activity_schedules', 'program_scope')) {
            $open = DB::table('activity_schedules')->where('program_scope', 'specific')
                ->whereNotExists(fn ($programs) => $programs->from('activity_schedule_program')->whereColumn('activity_schedule_program.activity_schedule_id', 'activity_schedules.id'))
                ->count();
            if (Schema::hasIndex('activity_schedules', ['program_scope'])) {
                Schema::table('activity_schedules', fn ($table) => $table->dropIndex(['program_scope']));
            }
            Schema::table('activity_schedules', fn ($table) => $table->dropColumn('program_scope'));
            $command->info('An activity is now for specific programs when it has some (program_scope was removed).'
                .($open ? " {$open} activity(ies) set to specific programs without any are now open to every program." : ''));
        }
        if (Schema::hasTable('activity_days') && Schema::hasColumn('activity_days', 'program_scope')) {
            if (! Schema::hasColumn('activity_days', 'own_audience')) {
                Schema::table('activity_days', fn ($table) => $table->boolean('own_audience')->default(false)->after('reminded_at'));
            }
            DB::table('activity_days')->update(['own_audience' => DB::raw('program_scope IS NOT NULL')]);
            Schema::table('activity_days', fn ($table) => $table->dropColumn('program_scope'));
            $command->info('The days with their own students are marked as such (own_audience); their programs say which (program_scope was removed).');
        }
    }

    private static function attendanceMarks(Command $command): void
    {
        if (! Schema::hasTable('attendances') || ! Schema::hasTable('attendance_marks') || ! Schema::hasColumn('attendances', 'check_in_time')) {
            return;
        }

        $moved = 0;
        foreach (['in' => 'check_in_time', 'out' => 'check_out_time'] as $type => $time) {
            $columns = collect(self::MARK_COLUMNS)->filter(fn (array $mark, string $column) => $mark[0] === $type && Schema::hasColumn('attendances', $column));
            $moved += DB::table('attendance_marks')->insertUsing(
                ['attendance_id', 'type', ...$columns->map(fn (array $mark) => $mark[1])->values()->all(), 'created_at', 'updated_at'],
                DB::table('attendances')
                    ->select(['id', DB::raw(DB::getPdo()->quote($type)), ...$columns->keys()->all(), 'created_at', 'updated_at'])
                    ->whereNotNull($time)
                    ->whereNotExists(fn ($marks) => $marks->from('attendance_marks')->whereColumn('attendance_marks.attendance_id', 'attendances.id')->where('attendance_marks.type', $type)),
            );
        }
        // (marked_at was the time of the Time In again)
        $gone = array_values(array_filter([...array_keys(self::MARK_COLUMNS), 'marked_at'], fn (string $column) => Schema::hasColumn('attendances', $column)));
        Schema::table('attendances', fn ($table) => $table->dropColumn($gone));
        $command->info("The Time In and Time Out of the attendances have their own table, attendance_marks ({$moved} moved).");
    }

    /** The day a record is for, from its activity, date and session (a record without a date: its activity's first day). */
    private static function activityDays(Command $command, string $name, string $label): void
    {
        if (! Schema::hasTable($name) || ! Schema::hasColumn($name, 'activity_schedule_id')) {
            return;
        }

        if (! Schema::hasColumn($name, 'activity_day_id')) {
            Schema::table($name, fn ($table) => $table->unsignedBigInteger('activity_day_id')->nullable()->after('id'));
        }
        DB::table($name)
            ->join('activity_days', fn ($day) => $day->on('activity_days.activity_schedule_id', '=', "{$name}.activity_schedule_id")
                ->on('activity_days.date', '=', "{$name}.attendance_date")
                ->on('activity_days.session', '=', "{$name}.session"))
            ->whereNull("{$name}.activity_day_id")
            ->update(["{$name}.activity_day_id" => DB::raw('activity_days.id')]);
        DB::table($name)->whereNull('activity_day_id')->whereNull('attendance_date')->update([
            'activity_day_id' => DB::raw("(SELECT first_day.id FROM activity_days AS first_day WHERE first_day.activity_schedule_id = {$name}.activity_schedule_id ORDER BY first_day.starts_at LIMIT 1)"),
        ]);
        // (of a day the activity no longer has: they were not shown or counted anywhere)
        $removed = DB::table($name)->whereNull('activity_day_id')->delete();

        // the foreign key of user_id keeps an index of its own when the old ones go
        if (! collect(Schema::getIndexes($name))->contains(fn (array $index) => $index['columns'][0] === 'user_id')) {
            Schema::table($name, fn ($table) => $table->index('user_id'));
        }
        foreach (Schema::getForeignKeys($name) as $key) {
            if ($key['columns'] === ['activity_schedule_id']) {
                Schema::table($name, fn ($table) => $table->dropForeign($key['name']));
            }
        }
        foreach (Schema::getIndexes($name) as $index) {
            if (! $index['primary'] && array_intersect($index['columns'], ['activity_schedule_id', 'attendance_date', 'session'])) {
                Schema::table($name, fn ($table) => $table->dropIndex($index['name']));
            }
        }
        Schema::table($name, fn ($table) => $table->dropColumn(array_values(array_filter(['activity_schedule_id', 'attendance_date', 'session'], fn (string $column) => Schema::hasColumn($name, $column)))));
        Schema::table($name, function ($table) use ($name) {
            $table->unsignedBigInteger('activity_day_id')->nullable(false)->change();
            $table->foreign('activity_day_id')->references('id')->on('activity_days')->cascadeOnDelete();
            $name === 'attendances' ? $table->unique(['activity_day_id', 'user_id']) : $table->index(['activity_day_id', 'user_id']);
        });

        $command->info("The {$label} now refer to their day (activity_day_id) instead of its activity, date and session."
            .($removed ? " {$removed} of a day the activity no longer has were removed." : ''));
    }
}
