<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The year levels (1-4) one day of an activity is limited to, when the day has its own participants
 * (activity_schedules.program_scope is set). No rows: every year level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedule_year_level', function (Blueprint $table) {
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->unsignedTinyInteger('year_level');

            $table->primary(['activity_schedule_id', 'year_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedule_year_level');
    }
};
