<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Participants no longer ask an administrator to sign their other device out from the sign-in page:
 * the administrator signs them out on the Sessions page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('session_revoke_requests');
    }

    public function down(): void
    {
        Schema::create('session_revoke_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }
};
