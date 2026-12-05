<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The activity roster (participants) only copied what the attendances table already holds,
 * and nothing read it, so it is removed. down() brings the empty table back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('participants');
    }

    public function down(): void
    {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('registered_at')->useCurrent();
            $table->enum('status', ['registered', 'attended', 'absent', 'dropped'])->default('registered');
            $table->timestamps();

            $table->unique(['activity_id', 'user_id']);
        });
    }
};
