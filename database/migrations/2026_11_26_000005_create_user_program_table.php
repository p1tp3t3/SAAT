<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's current program (their enrollment of the current semester keeps it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_program', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('program_id')->index()->constrained('program')->cascadeOnUpdate();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_program');
    }
};
