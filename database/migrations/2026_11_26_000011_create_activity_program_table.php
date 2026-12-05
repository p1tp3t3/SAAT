<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The programs an activity is limited to (program_scope = specific).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_program', function (Blueprint $table) {
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['activity_id', 'program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_program');
    }
};
