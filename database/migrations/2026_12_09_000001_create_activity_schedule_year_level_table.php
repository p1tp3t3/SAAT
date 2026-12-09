<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The year levels a schedule (activity_schedules) is limited to, one row each; none: every year level. A day with its own participants has
 * its own (activity_day_year_level).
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
