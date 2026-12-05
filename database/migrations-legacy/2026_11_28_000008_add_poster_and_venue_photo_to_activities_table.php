<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An activity's poster and a photo of its venue (paths on the private "local" disk, served by a signed-in route).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('poster_path')->nullable()->after('description');
            $table->string('venue_photo_path')->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['poster_path', 'venue_photo_path']);
        });
    }
};
