<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Activity Manager" is now "Activity Organizer": the role (its accounts keep it), and the activity's owner column
 * (manager_id -> organizer_id). The reverse of 2026_11_28_000001_rename_organizer_to_activity_manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activities', 'manager_id')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->renameColumn('manager_id', 'organizer_id');
            });
        }

        DB::table('roles')->where('name', 'Activity Manager')->update([
            'name' => 'Activity Organizer',
            'display_name' => 'Activity Organizer',
            'description' => 'User who creates and organizes activities',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('activities', 'organizer_id')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->renameColumn('organizer_id', 'manager_id');
            });
        }

        DB::table('roles')->where('name', 'Activity Organizer')->update([
            'name' => 'Activity Manager',
            'display_name' => 'Activity Manager',
            'description' => 'User who creates and manages activities',
        ]);
    }
};
