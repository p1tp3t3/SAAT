<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One day of an activity, when the day has its own students (activity_days.own_audience), limited to sections: for a program and year level with sections listed here, only the students of those
 * sections can attend. A program and year level with none listed: all of its students.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_day_section', function (Blueprint $table) {
            $table->foreignId('activity_day_id')->constrained('activity_days')->cascadeOnDelete();
            // a section an activity is for cannot be removed
            $table->foreignId('program_section_id')->constrained('program_sections')->restrictOnDelete();

            $table->primary(['activity_day_id', 'program_section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_day_section');
    }
};
