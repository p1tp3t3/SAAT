<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Activities no longer have a maximum number of participants (it was never enforced: only shown), nor does the
 * Settings page have a default for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activities', 'max_participants')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropColumn('max_participants');
            });
        }
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->unsignedInteger('max_participants')->nullable()->after('manager_id');
        });
    }
};
