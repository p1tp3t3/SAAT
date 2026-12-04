<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * There is no late status any more: everyone who checks in is present. Records marked late become present, and
 * the activity's check-in / check-out windows (the late cutoff, and a time-out window nothing used) are dropped.
 * Rolling back brings the columns back (30 minutes each); the records stay present.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('attendances')->where('status', 'late')->update(['status' => 'present']);

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['check_in_window_minutes', 'check_out_window_minutes']);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->unsignedInteger('check_in_window_minutes')->default(30)->after('max_participants');
            $table->unsignedInteger('check_out_window_minutes')->default(30)->after('check_in_window_minutes');
        });
    }
};
