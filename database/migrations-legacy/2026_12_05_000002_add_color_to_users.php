<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.color: the colour of a staff account (administrator, activity manager, program head), used for the
 * activities they create on the activity calendar. Existing staff get their role's colour now: administrators
 * blue, activity managers red, and each program head a colour of their own (App\Models\User::suggestedColor).
 */
return new class extends Migration
{
    private const ADMINISTRATOR = '#2563eb';

    private const ACTIVITY_MANAGER = '#dc2626';

    private const PROGRAM_HEADS = ['#7c3aed', '#16a34a', '#ea580c', '#0891b2', '#db2777', '#ca8a04', '#4f46e5', '#0d9488', '#9333ea', '#65a30d'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('color', 7)->nullable()->after('activate');
        });

        $roles = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->get(['user_roles.user_id', 'roles.name'])->groupBy('user_id');
        $heads = 0;

        foreach ($roles as $userId => $rows) {
            $names = $rows->pluck('name');
            $color = match (true) {
                $names->contains('Administrator') => self::ADMINISTRATOR,
                $names->contains('Activity Manager') => self::ACTIVITY_MANAGER,
                $names->contains('Program Head') => self::PROGRAM_HEADS[$heads++ % count(self::PROGRAM_HEADS)],
                default => null,
            };

            if ($color) {
                DB::table('users')->where('id', $userId)->update(['color' => $color]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
