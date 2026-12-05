<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('start_date');
            $table->dateTime('end_date')->nullable();
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius')->nullable()->default(100);
            $table->boolean('geofence_enabled')->default(false);
            $table->string('qr_code', 2048)->nullable();
            $table->enum('status', ['pending', 'active', 'completed', 'cancelled'])->default('pending');
            $table->unsignedInteger('max_participants')->nullable();
            $table->unsignedInteger('check_in_window_minutes')->default(30);
            $table->unsignedInteger('check_out_window_minutes')->default(30);
            // "all" = open to every program; "specific" = only the program ids listed in program_ids.
            $table->string('program_scope', 16)->default('all')->index();
            $table->json('program_ids')->nullable();
            $table->string('attendance_requirement', 32)->default('all_eligible_participants');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
