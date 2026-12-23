<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: a student's attendance on a day (time slot) of an activity (present, late or absent), with where they were
 * at Time In. Its Time In and Time Out, with their photos, are in attendance_marks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            // the day (time slot) of the activity it is for
            $table->foreignId('activity_day_id')->constrained('activity_days')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('status', ['present', 'late', 'absent'])->default('present');
            $table->string('remarks')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->decimal('distance_from_event', 10, 2)->nullable();
            // the kiosk (kiosks.id, a later table) it was taken at, its Time In and its Time Out; null: not at a kiosk
            $table->unsignedBigInteger('kiosk_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['activity_day_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
