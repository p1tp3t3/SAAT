<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The programs one day of an activity is limited to (activity_days.program_scope = specific).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_day_program', function (Blueprint $table) {
            $table->foreignId('activity_day_id')->constrained('activity_days')->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnDelete();

            $table->primary(['activity_day_id', 'program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_day_program');
    }
};
