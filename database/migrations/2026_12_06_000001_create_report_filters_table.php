<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The report filters each administrator, activity organizer and program head saves on Generate Report: the type of
 * report, its period (a date range, or a school year and optionally a semester) and optionally a program (attendance
 * reports) or a role (an administrator's reports). Each saved filter generates its report as a PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100)->nullable();
            // attendance | activities | students | analytics, an administrator's: users | logs
            $table->string('type', 20);
            // dates | term
            $table->string('period', 10);
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->foreignId('school_year_id')->nullable()->constrained('school_years')->cascadeOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('program')->nullOnDelete();
            // an administrator's reports: the role of the accounts (Administrator, Activity Organizer, Program Head, Participant)
            $table->string('role', 40)->nullable();
            // and for students, their year level (1-4)
            $table->unsignedTinyInteger('year_level')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_filters');
    }
};
