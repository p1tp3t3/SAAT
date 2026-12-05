<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The attendance kiosk is gone (students scan the activity's QR code, shown on a screen or printed), and with it
 * the kiosk's access code.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activities', 'access_code')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropUnique(['access_code']);
            });
            Schema::table('activities', function (Blueprint $table) {
                $table->dropColumn('access_code');
            });
        }
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('access_code', 6)->nullable()->unique()->after('qr_code');
        });
    }
};
