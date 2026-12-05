<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School years, their semesters, and each student's enrollment per semester (program + year level),
 * so a student's previous programs and year levels are kept.
 * user_program stays the student's current program (kept in sync when they are enrolled in the current semester).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique(); // e.g. 2026-2027
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            // the school year this semester belongs to
            $table->foreignId('school_year_id')->constrained('school_years')->cascadeOnDelete();
            // two semesters per school year (no summer)
            $table->enum('term', ['first', 'second']);
            // the current semester is the one whose dates include today
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->unique(['school_year_id', 'term']);
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semesters')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('program')->restrictOnDelete();
            // 1-4; empty for records carried over before year levels were tracked
            $table->unsignedTinyInteger('year_level')->nullable();
            $table->enum('status', ['enrolled', 'dropped', 'graduated'])->default('enrolled');
            $table->timestamps();

            $table->unique(['user_id', 'semester_id']);
        });

        $this->seedCurrentTerm();
    }

    /**
     * SY 2026-2027 (its 1st semester, Aug-Dec 2026, is the current one by date) and an enrollment in it for every participant who already has a program.
     */
    private function seedCurrentTerm(): void
    {
        $now = now();

        $schoolYearId = DB::table('school_years')->insertGetId([
            'name' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2027-05-31',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $firstSemesterId = DB::table('semesters')->insertGetId([
            'school_year_id' => $schoolYearId,
            'term' => 'first',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-31',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('semesters')->insert([
            'school_year_id' => $schoolYearId,
            'term' => 'second',
            'start_date' => '2027-01-01',
            'end_date' => '2027-05-31',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $participantRoleId = DB::table('roles')->where('name', 'Participant')->value('id');
        if (! $participantRoleId) {
            return;
        }

        $current = DB::table('user_program')
            ->join('user_roles', 'user_roles.user_id', '=', 'user_program.user_id')
            ->where('user_roles.role_id', $participantRoleId)
            ->select('user_program.user_id', 'user_program.program_id')
            ->get();

        foreach ($current as $row) {
            DB::table('enrollments')->insertOrIgnore([
                'user_id' => $row->user_id,
                'semester_id' => $firstSemesterId,
                'program_id' => $row->program_id,
                'year_level' => null,
                'status' => 'enrolled',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('semesters');
        Schema::dropIfExists('school_years');
    }
};
