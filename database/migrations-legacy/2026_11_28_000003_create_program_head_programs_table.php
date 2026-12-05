<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The programs a Program Head monitors (one head can hold several programs).
 * Participants keep their single program in user_program.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_head_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('program')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_head_programs');
    }
};
