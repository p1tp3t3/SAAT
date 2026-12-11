<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts (the name is on the profile), password reset tokens and sessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            // the school id of any account (a student number, or an employee number)
            $table->string('id_number', 64)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // a deactivated account cannot sign in
            $table->boolean('activate')->default(true);
            // a staff account's colour: its activities on the calendar
            $table->string('color', 7)->nullable();
            // set on the first sign-in: they checked their profile and chose their own password (account setup)
            $table->boolean('already_updated_profile')->default(false);
            $table->boolean('already_updated_password')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
