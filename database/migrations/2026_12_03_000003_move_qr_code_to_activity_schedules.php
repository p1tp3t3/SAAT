<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Each day of an activity has its own attendance QR code (activity_schedules.qr_code): a day's QR only checks
 * students in on that day. The activity's code goes to its first day (QR codes already printed keep working
 * there); the other days get new codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->string('qr_code', 64)->nullable()->unique()->after('ends_at');
        });

        DB::table('activities')->orderBy('id')->each(function ($activity) {
            $days = DB::table('activity_schedules')->where('activity_id', $activity->id)->orderBy('starts_at')->pluck('id');
            foreach ($days as $index => $dayId) {
                DB::table('activity_schedules')->where('id', $dayId)->update([
                    'qr_code' => $index === 0 && filled($activity->qr_code) ? $activity->qr_code : Str::random(32),
                ]);
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('qr_code');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('qr_code')->nullable()->after('manager_id');
        });

        // the activity takes its first day's code
        DB::table('activities')->orderBy('id')->each(function ($activity) {
            $code = DB::table('activity_schedules')->where('activity_id', $activity->id)->orderBy('starts_at')->value('qr_code');
            DB::table('activities')->where('id', $activity->id)->update(['qr_code' => $code]);
        });

        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->dropUnique(['qr_code']);
            $table->dropColumn('qr_code');
        });
    }
};
