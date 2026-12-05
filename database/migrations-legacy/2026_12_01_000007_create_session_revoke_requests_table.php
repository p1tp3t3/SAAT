<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A participant is signed in on one device at a time. When they cannot sign in on a new device (their account is
 * still signed in elsewhere), they ask an administrator to sign the other device out: one row per request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_revoke_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // the new device that was refused
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending, approved, dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_revoke_requests');
    }
};
