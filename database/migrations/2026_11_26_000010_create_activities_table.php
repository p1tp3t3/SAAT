<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reusable activities: each is held one or more times (its schedules: activity_schedules), and archived once it is
 * no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            // ACT-2026-1208-01: the date it was created and its number that day (Activity::nextActivityNumber)
            $table->string('activity_number', 24)->unique();
            $table->string('title');
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            // archived: kept for its attendance records, hidden and closed to attendance
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
