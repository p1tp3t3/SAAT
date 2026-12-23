<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The days of a schedule (a date can have several time slots: sessions 1, 2, ... for different students), each with its own times, QR code, status and place (map pin and check-in radius).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->date('date');
            // the time slot of the date: 1, and 2, 3, ... when the date has several (e.g. a morning and an afternoon)
            $table->unsignedTinyInteger('session')->default(1);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // registration (Time In) opens this many minutes before it starts (ActivityDay::REGISTRATION_MINUTES)
            $table->unsignedTinyInteger('registration_minutes')->default(30);
            $table->string('qr_code', 64)->nullable()->unique();
            // pending, active, completed or cancelled
            $table->string('status', 16)->default('pending')->index();
            // when its "starts soon" notifications were sent
            $table->timestamp('reminded_at')->nullable();
            // the day has its own students (else the activity's): its programs (none: every program) in activity_day_program,
            // its year levels (none: every year level) in activity_day_year_level
            $table->boolean('own_audience')->default(false);
            $table->string('location')->nullable();
            // the venue photo's file name (storage)
            $table->string('venue_photo')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius')->nullable();
            $table->timestamps();

            $table->unique(['activity_schedule_id', 'date', 'session']);
            $table->index(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_days');
    }
};
