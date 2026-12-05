<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The days of an activity, each with its own times, QR code, status and place (map pin and check-in radius).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('qr_code', 64)->nullable()->unique();
            // pending, active, completed or cancelled
            $table->string('status', 16)->default('pending')->index();
            // when its "starts soon" notifications were sent
            $table->timestamp('reminded_at')->nullable();
            $table->string('location')->nullable();
            // the venue photo's file name (storage)
            $table->string('venue_photo')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius')->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'date']);
            $table->index(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedules');
    }
};
