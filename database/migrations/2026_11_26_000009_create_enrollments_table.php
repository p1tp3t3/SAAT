<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's program and year level in each semester (a student who shifts has a newer one in the same semester), and
 * their section then when the program is divided into sections (one of its program and year level).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semesters');
            $table->foreignId('program_id')->constrained('program');
            $table->unsignedTinyInteger('year_level')->nullable();
            // a section with students cannot be removed
            $table->foreignId('program_section_id')->nullable()->constrained('program_sections')->restrictOnDelete();
            $table->enum('status', ['enrolled', 'dropped', 'graduated'])->default('enrolled');
            $table->timestamps();

            // several in a semester for a student who shifts (the newest one counts)
            $table->index(['user_id', 'semester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
