<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance requests: a Time In / Time Out sent at the kiosk with an ID number and a photo (a student without internet on
 * their phone). An organizer approves it (it becomes an attendance) or rejects it with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_requests', function (Blueprint $table) {
            $table->id();
            // made by the kiosk: a request it sends again (the answer was lost) is saved once
            $table->uuid('client_id')->unique();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // the kiosk it was sent at
            $table->foreignId('kiosk_id')->nullable()->constrained('kiosks')->nullOnDelete();
            $table->date('attendance_date');
            // the time slot of the date it is for (activity_days.session)
            $table->unsignedTinyInteger('session')->default(1);
            $table->enum('mode', ['time-in', 'time-out']);
            // when the student submitted it at the kiosk (created_at: when the server received it, later if the kiosk was offline)
            $table->dateTime('submitted_at');
            // the photo's file name (storage)
            $table->string('face_photo');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            // why it was rejected
            $table->string('reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['activity_schedule_id', 'user_id', 'attendance_date', 'session'], 'attendance_requests_student_day_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_requests');
    }
};
