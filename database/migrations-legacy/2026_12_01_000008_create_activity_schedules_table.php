<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An activity's schedule: one row per day it runs (a one-day activity has one, a week-long one seven), each day
 * with its own start and end time. Attendance is taken per day: attendances.attendance_date is the day a
 * record belongs to, and a student has at most one record per activity per day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            $table->unique(['activity_id', 'date']);
            $table->index(['starts_at', 'ends_at']);
        });

        // every existing activity: one day, from its start to its end
        $now = now();
        DB::table('activities')->whereNotNull('start_date')->orderBy('id')->each(function ($activity) use ($now) {
            DB::table('activity_schedules')->insert([
                'activity_id' => $activity->id,
                'date' => substr((string) $activity->start_date, 0, 10),
                'starts_at' => $activity->start_date,
                'ends_at' => $activity->end_date ?? $activity->start_date,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->date('attendance_date')->nullable()->after('user_id');
        });

        // existing records belong to their activity's (only) day
        DB::table('attendances')->orderBy('id')->each(function ($attendance) {
            $start = DB::table('activities')->where('id', $attendance->activity_id)->value('start_date');
            DB::table('attendances')->where('id', $attendance->id)->update([
                'attendance_date' => substr((string) ($start ?? $attendance->check_in_time), 0, 10),
            ]);
        });

        // one record per student per day (the new index also serves the activity_id foreign key)
        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(['activity_id', 'user_id', 'attendance_date'], 'attendances_activity_user_date_unique');
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique(['activity_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // back to one record per activity: keep each student's first day
        $keep = DB::table('attendances')->selectRaw('MIN(id) as id')->groupBy('activity_id', 'user_id')->pluck('id');
        DB::table('attendances')->whereNotIn('id', $keep)->delete();

        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(['activity_id', 'user_id']);
        });
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique('attendances_activity_user_date_unique');
            $table->dropColumn('attendance_date');
        });

        Schema::dropIfExists('activity_schedules');
    }
};
