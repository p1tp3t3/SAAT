<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The kiosks that take the attendance of a day of an activity (none: every kiosk of its organizer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_day_kiosk', function (Blueprint $table) {
            $table->foreignId('activity_day_id')->constrained('activity_days')->cascadeOnDelete();
            $table->foreignId('kiosk_id')->index()->constrained('kiosks')->cascadeOnDelete();

            $table->primary(['activity_day_id', 'kiosk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_day_kiosk');
    }
};
