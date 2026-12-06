<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP addresses an administrator blocked (System > Security Monitor; App\Models\BlockedIp): every request from one
 * is refused until it is unblocked or its block ends (expires_at; null: until unblocked). Blocks kept before in
 * system_settings (blocked_ips) are moved here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address', 45)->unique();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        $this->moveOldBlocks();
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_ips');
    }

    /** The blocks kept in system_settings before this table (still in force), then that setting is removed. */
    private function moveOldBlocks(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        $old = json_decode((string) DB::table('system_settings')->where('key', 'blocked_ips')->value('value'), true);
        foreach (is_array($old) ? $old : [] as $block) {
            if (! is_array($block) || blank($block['ip'] ?? null) || (filled($block['expires_at'] ?? null) && now()->greaterThan($block['expires_at']))) {
                continue;
            }

            DB::table('blocked_ips')->insertOrIgnore([
                'ip_address' => $block['ip'],
                'blocked_by' => null,
                'expires_at' => filled($block['expires_at'] ?? null) ? date('Y-m-d H:i:s', strtotime($block['expires_at'])) : null,
                'created_at' => filled($block['blocked_at'] ?? null) ? date('Y-m-d H:i:s', strtotime($block['blocked_at'])) : now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('system_settings')->where('key', 'blocked_ips')->delete();
    }
};
