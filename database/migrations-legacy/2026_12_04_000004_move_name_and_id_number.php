<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - users.name is dropped: the name is kept once, in its parts on the profile (first, middle, last, suffix),
 *   and the full name is put together from them (User::name).
 * - profiles.participant_number moves to users.id_number (the school id of any account).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('id_number', 64)->nullable()->unique()->after('email');
        });

        $now = now();
        $profiles = DB::table('profiles')->get()->keyBy('user_id');

        DB::table('users')->orderBy('id')->each(function ($user) use ($profiles, $now) {
            $profile = $profiles->get($user->id);

            if ($profile?->participant_number) {
                DB::table('users')->where('id', $user->id)->update(['id_number' => $profile->participant_number]);
            }

            // the name is only on the account (no parts yet): split it into the profile so it is not lost
            if (! $profile || (blank($profile->first_name) && blank($profile->last_name))) {
                $words = preg_split('/\s+/', trim((string) $user->name), 2);
                DB::table('profiles')->updateOrInsert(
                    ['user_id' => $user->id],
                    ['first_name' => $words[0] ?? null, 'last_name' => $words[1] ?? null, 'created_at' => $profile->created_at ?? $now, 'updated_at' => $now],
                );
            }
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropUnique('profiles_participant_number_unique');
        });
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('participant_number');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->default('')->after('id');
        });
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('participant_number', 64)->nullable()->unique()->after('suffix');
        });

        $profiles = DB::table('profiles')->get()->keyBy('user_id');

        DB::table('users')->orderBy('id')->each(function ($user) use ($profiles) {
            $profile = $profiles->get($user->id);
            $name = implode(' ', array_filter([$profile?->first_name, $profile?->middle_name, $profile?->last_name, $profile?->suffix], fn ($part) => filled($part)));
            DB::table('users')->where('id', $user->id)->update(['name' => $name]);

            if ($profile && $user->id_number) {
                DB::table('profiles')->where('user_id', $user->id)->update(['participant_number' => $user->id_number]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_id_number_unique');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('id_number');
        });
    }
};
