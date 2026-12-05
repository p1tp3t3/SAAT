<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications are stored now (Laravel's notifications table: one row per user and notification, with read_at)
 * instead of being built from what happened and hidden with dismissed_notifications / users.notifications_cleared_at.
 * activity_schedules.reminded_at: when the "starts soon" notifications of a day were sent (once per day).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['notifiable_type', 'notifiable_id', 'created_at']);
            });
        }

        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('status');
        });

        Schema::dropIfExists('dismissed_notifications');

        if (Schema::hasColumn('users', 'notifications_cleared_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('notifications_cleared_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('notifications_cleared_at')->nullable()->after('activate');
        });

        Schema::create('dismissed_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('notification_id');
            $table->timestamps();
            $table->unique(['user_id', 'notification_id']);
        });

        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });

        Schema::dropIfExists('notifications');
    }
};
