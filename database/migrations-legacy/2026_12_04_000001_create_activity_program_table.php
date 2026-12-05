<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The programs an activity is limited to (program_scope = specific) move from the JSON column
 * activities.program_ids to their own table, one row per activity and program.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_program', function (Blueprint $table) {
            // a link row: the pair is its key (no id of its own)
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('program')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['activity_id', 'program_id']);
            $table->index('program_id');
        });

        $programIds = DB::table('program')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $now = now();

        DB::table('activities')->where('program_scope', 'specific')->whereNotNull('program_ids')->orderBy('id')
            ->each(function ($activity) use ($programIds, $now) {
                $ids = array_unique(array_map('intval', (array) json_decode((string) $activity->program_ids, true)));
                $rows = collect($ids)
                    // a program deleted since then is skipped
                    ->filter(fn (int $id) => in_array($id, $programIds, true))
                    ->map(fn (int $id) => ['activity_id' => $activity->id, 'program_id' => $id, 'created_at' => $now, 'updated_at' => $now])
                    ->values()
                    ->all();

                DB::table('activity_program')->insert($rows);
            });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('program_ids');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->json('program_ids')->nullable()->after('program_scope');
        });

        DB::table('activity_program')->orderBy('activity_id')->get()->groupBy('activity_id')
            ->each(fn ($rows, $activityId) => DB::table('activities')->where('id', $activityId)
                ->update(['program_ids' => json_encode($rows->pluck('program_id')->map(fn ($id) => (int) $id)->values()->all())]));

        Schema::dropIfExists('activity_program');
    }
};
