<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SAAT calls everyone who attends activities a "participant", not a "student".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropUnique('profiles_student_number_unique');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->renameColumn('student_number', 'participant_number');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->unique('participant_number');
        });

        // Attendance requirement: participants who are enrolled in a program.
        DB::table('activities')
            ->where('attendance_requirement', 'all_eligible_students')
            ->update(['attendance_requirement' => 'program_enrolled_participants']);

        DB::table('roles')
            ->where('name', 'Participant')
            ->update(['description' => 'Person who participates in activities']);
    }

    public function down(): void
    {
        DB::table('activities')
            ->where('attendance_requirement', 'program_enrolled_participants')
            ->update(['attendance_requirement' => 'all_eligible_students']);

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropUnique('profiles_participant_number_unique');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->renameColumn('participant_number', 'student_number');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->unique('student_number');
        });
    }
};
