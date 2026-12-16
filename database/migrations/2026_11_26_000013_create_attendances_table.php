<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: a student's Time In / Time Out on a day of an activity (present, late or absent), with where
 * they were, their photos, and when they confirmed they are at the activity (ticked before submitting).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('attendance_date')->nullable();
            // the time slot of the date it is for (activity_days.session)
            $table->unsignedTinyInteger('session')->default(1);
            $table->dateTime('check_in_time');
            $table->dateTime('check_out_time')->nullable();
            $table->enum('status', ['present', 'late', 'absent'])->default('present');
            $table->string('remarks')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->decimal('distance_from_event', 10, 2)->nullable();
            // the Time In / Time Out photos' file names (storage)
            $table->string('face_photo')->nullable();
            $table->string('face_photo_out')->nullable();
            // when the student confirmed (the checkbox under the photo) they are at the activity, at Time In / Time Out
            $table->dateTime('agreed_at')->nullable();
            $table->dateTime('agreed_out_at')->nullable();
            // the kiosks (kiosks.id, a later table) it was taken at, at Time In / Time Out; null: not at a kiosk
            $table->unsignedBigInteger('kiosk_id')->nullable()->index();
            $table->unsignedBigInteger('kiosk_out_id')->nullable()->index();
            $table->dateTime('marked_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_schedule_id', 'user_id', 'attendance_date', 'session'], 'attendances_schedule_user_session_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
