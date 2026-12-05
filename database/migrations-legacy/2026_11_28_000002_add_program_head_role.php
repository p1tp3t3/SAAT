<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Program Head: monitors attendance and analytics of the students in their own program (read-only).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('roles')->updateOrInsert(
            ['name' => 'Program Head'],
            ['display_name' => 'Program Head', 'description' => 'Monitors the attendance and analytics of their program', 'created_at' => $now, 'updated_at' => $now],
        );

    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('name', 'Program Head')->value('id');

        if ($roleId) {
            DB::table('user_roles')->where('role_id', $roleId)->delete();
            DB::table('roles')->where('id', $roleId)->delete();
        }
    }
};
