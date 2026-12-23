<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Time In and the Time Out of an attendance: one row each, with when it was taken, its photo, and when the student
 * confirmed (the checkbox under the photo) they are at the activity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
            // in: the Time In; out: the Time Out
            $table->enum('type', ['in', 'out']);
            $table->dateTime('marked_at');
            // the photo's file name (storage)
            $table->string('face_photo')->nullable();
            $table->dateTime('agreed_at')->nullable();
            $table->timestamps();

            $table->unique(['attendance_id', 'type']);
            $table->index(['type', 'marked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_marks');
    }
};
