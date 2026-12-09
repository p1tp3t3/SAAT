<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The schedules of the reusable activities (activities): each time one is held, who organizes it and who it is for
 * (every program or some: activity_schedule_program; every year level or some). Its days, times and places are in activity_days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            // the activity it is a schedule of, and which one (1, 2, ...): with its first date, its own number, 2026-10-01-02
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->unique(['activity_id', 'sequence']);
            // its own title in its activity ("Batch 2"; none: "Schedule 2")
            $table->string('schedule_title')->nullable();
            $table->text('description')->nullable();
            // the poster's file name (storage)
            $table->string('poster')->nullable();
            // all programs, or specific ones (activity_schedule_program); the year levels: activity_schedule_year_level
            $table->string('program_scope', 16)->default('all')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedules');
    }
};
