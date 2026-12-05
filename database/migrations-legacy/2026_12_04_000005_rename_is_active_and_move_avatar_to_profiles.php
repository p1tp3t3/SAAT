<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - users.is_active is renamed users.activate (false = the account is deactivated and cannot sign in).
 * - users.avatar (the profile picture's file name) moves to profiles.avatar, with the rest of the person's details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('is_active', 'activate');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->string('avatar')->nullable()->after('contact_number');
        });
        DB::table('users')->whereNotNull('avatar')->orderBy('id')->each(fn ($user) => DB::table('profiles')->where('user_id', $user->id)->update(['avatar' => $user->avatar]));
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar')->nullable()->after('password');
        });
        DB::table('profiles')->whereNotNull('avatar')->orderBy('user_id')->each(fn ($profile) => DB::table('users')->where('id', $profile->user_id)->update(['avatar' => $profile->avatar]));
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('avatar');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('activate', 'is_active');
        });
    }
};
