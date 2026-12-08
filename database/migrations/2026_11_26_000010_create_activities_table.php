<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The activities: who organizes them and who they are for (every program or some: activity_program;
 * every year level or some). Their days, times and places are in activity_schedules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            // the poster's file name (storage)
            $table->string('poster')->nullable();
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            // archived: kept for its attendance records, hidden and closed to attendance
            $table->timestamp('archived_at')->nullable()->index();
            // all programs, or specific ones (activity_program)
            $table->string('program_scope', 16)->default('all')->index();
            // the year levels it is limited to (none: every year level)
            $table->json('year_levels')->nullable();
            // registration (Time In) opens this many minutes before each start (Activity::REGISTRATION_MINUTES)
            $table->unsignedTinyInteger('registration_minutes')->default(30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
