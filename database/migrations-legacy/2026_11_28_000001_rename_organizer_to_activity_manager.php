<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Activity Organizer" is now "Activity Manager": the role, and the activity's owner column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->renameColumn('organizer_id', 'manager_id');
        });

        DB::table('roles')->where('name', 'Activity Organizer')->update([
            'name' => 'Activity Manager',
            'display_name' => 'Activity Manager',
            'description' => 'User who creates and manages activities',
        ]);
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->renameColumn('manager_id', 'organizer_id');
        });

        DB::table('roles')->where('name', 'Activity Manager')->update([
            'name' => 'Activity Organizer',
            'display_name' => 'Activity Organizer',
            'description' => 'User who organizes and manages activities',
        ]);
    }
};
