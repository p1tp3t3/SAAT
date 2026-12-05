<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The attendance kiosk's access code: 6 characters, unique per activity. The kiosk's link carries it encrypted,
 * /kiosk/{encrypted access code} (App\Support\KioskLink); staff can replace it, which stops the old links from
 * working. Existing activities get one now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('access_code', 6)->nullable()->unique()->after('qr_code');
        });

        DB::table('activities')->whereNull('access_code')->orderBy('id')->pluck('id')->each(
            fn (int $id) => DB::table('activities')->where('id', $id)->update(['access_code' => $this->newAccessCode()])
        );
    }

    /** A unique 6-character code (kept here: the app no longer has a kiosk, see the drop_access_code migration). */
    private function newAccessCode(): string
    {
        $characters = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $characters[random_int(0, strlen($characters) - 1)];
            }
        } while (DB::table('activities')->where('access_code', $code)->exists());

        return $code;
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropUnique(['access_code']);
            $table->dropColumn('access_code');
        });
    }
};
