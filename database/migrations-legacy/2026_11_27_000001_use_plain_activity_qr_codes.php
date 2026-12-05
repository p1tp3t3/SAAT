<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * QR codes are drawn in the browser from the activity's code, as a link with the code in its
 * `code` parameter. Activities that still store a whole check-in URL as their code get a plain code.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('activities')
            ->where(fn ($query) => $query->whereNull('qr_code')->orWhere('qr_code', 'like', 'http%')->orWhere('qr_code', ''))
            ->orderBy('id')
            ->each(fn ($activity) => DB::table('activities')->where('id', $activity->id)->update(['qr_code' => Str::random(32)]));
    }

    public function down(): void
    {
        // The old URLs pointed at a development host; they are not restored.
    }
};
