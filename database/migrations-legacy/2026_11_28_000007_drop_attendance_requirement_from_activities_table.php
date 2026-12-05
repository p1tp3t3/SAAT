<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activities no longer have an attendance requirement: everyone an activity is open to (its programs and
 * year levels) is expected, which was the default ("all eligible participants").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('attendance_requirement');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->enum('attendance_requirement', ['program_enrolled_participants', 'all_eligible_participants'])->default('all_eligible_participants');
        });
    }
};
