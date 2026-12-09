<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The programs a schedule of an activity is limited to (program_scope = specific).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedule_program', function (Blueprint $table) {
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['activity_schedule_id', 'program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedule_program');
    }
};
