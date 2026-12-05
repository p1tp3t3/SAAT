<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each day of an activity has its own status (activity_schedules.status: pending, active, completed or
 * cancelled): a day can be cancelled, started or completed on its own. The activity's status is worked out from
 * its days (Activity::status). A cancelled activity's days are cancelled; the others take the status their
 * times give them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->string('status', 16)->default('pending')->index()->after('qr_code');
        });

        $now = now();
        DB::table('activities')->orderBy('id')->each(function ($activity) use ($now) {
            DB::table('activity_schedules')->where('activity_id', $activity->id)->orderBy('id')->each(function ($day) use ($activity, $now) {
                $status = match (true) {
                    $activity->status === 'cancelled' => 'cancelled',
                    $now->lt($day->starts_at) => 'pending',
                    $now->lte($day->ends_at) => 'active',
                    default => 'completed',
                };
                DB::table('activity_schedules')->where('id', $day->id)->update(['status' => $status]);
            });
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('status')->default('pending')->after('manager_id');
        });

        // the activity's status from its days' (as Activity::status works it out)
        DB::table('activities')->orderBy('id')->each(function ($activity) {
            $statuses = DB::table('activity_schedules')->where('activity_id', $activity->id)->pluck('status');
            $status = match (true) {
                $statuses->isEmpty() => 'pending',
                $statuses->every(fn ($status) => $status === 'cancelled') => 'cancelled',
                $statuses->contains('active') || ($statuses->contains('completed') && $statuses->contains('pending')) => 'active',
                $statuses->contains('pending') => 'pending',
                default => 'completed',
            };
            DB::table('activities')->where('id', $activity->id)->update(['status' => $status]);
        });

        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
    }
};
