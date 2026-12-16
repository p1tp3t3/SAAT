<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The attendance kiosks of an activity (Kiosk K-7QX4MB...): each has its own link and QR codes, and runs on one device. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiosks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            // K-7QX4MB: random, not counted up (Kiosk::newKioskCode)
            $table->string('kiosk_code', 24)->unique();
            // the color of its pin on the maps (#rrggbb), another one for each kiosk of an activity (Kiosk::newColor)
            $table->string('color', 7);
            // its QR codes change after each student who submits with one: which ones it shows now, and whether they were used
            $table->unsignedInteger('qr_version')->default(0);
            $table->boolean('qr_used')->default(false);
            // the device it runs on (a hash of the token in its browser's cookie); null: none, so a device can start it
            $table->string('device_hash', 64)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            // where that device is, for the maps (null: not known, or it does not share it)
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy', 10, 2)->nullable();
            $table->dateTime('located_at')->nullable();
            $table->timestamps();
        });

        // the kiosks of an attendance (an older table; a database without these columns gets them, with their keys, by migrate:adopt-clean)
        if (Schema::hasColumn('attendances', 'kiosk_id')) {
            Schema::table('attendances', function (Blueprint $table) {
                $table->foreign('kiosk_id')->references('id')->on('kiosks')->nullOnDelete();
                $table->foreign('kiosk_out_id')->references('id')->on('kiosks')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropForeign(['kiosk_id']);
            $table->dropForeign(['kiosk_out_id']);
        });
        Schema::dropIfExists('kiosks');
    }
};
