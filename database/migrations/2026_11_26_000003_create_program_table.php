<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The academic programs (e.g. BSIT); an archived one is kept for its records. has_sections: the administrator divides its
 * students into sections (program_sections), e.g. a program with more than 100 students in a year level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program', function (Blueprint $table) {
            $table->id();
            $table->string('program_name')->unique();
            $table->string('abbreviation', 32)->unique();
            $table->boolean('has_sections')->default(false);
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program');
    }
};
