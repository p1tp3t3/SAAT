<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sections of a program's year level (e.g. BSIT 1st Year: A, B), for a program with sectioning on
 * (program.has_sections). Its students are put in one each semester (enrollments.program_section_id, so this table
 * comes before enrollments).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('program')->cascadeOnDelete();
            $table->unsignedTinyInteger('year_level');
            $table->string('name', 32);
            // archived: kept for the students and activities that have it, but no longer given to anyone
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['program_id', 'year_level', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_sections');
    }
};
