<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded files are recorded by their file name only; each kind of file has a fixed folder on the "local" disk
 * that the model adds (User::AVATAR_DIRECTORY, Activity::imageDirectory(), Attendance::PHOTO_DIRECTORY).
 * The *_path columns lose the "_path" (avatar, poster, venue_photo, face_photo, face_photo_out), and the folder is taken off the values already saved.
 */
return new class extends Migration
{
    /** table => [old column => new column] */
    private const COLUMNS = [
        'users' => ['avatar_path' => 'avatar'],
        'activities' => ['poster_path' => 'poster', 'venue_photo_path' => 'venue_photo'],
        'attendances' => ['face_photo_path' => 'face_photo', 'face_photo_out_path' => 'face_photo_out'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $old => $new) {
                    $blueprint->renameColumn($old, $new);
                }
            });

            // "avatars/abc.jpg" -> "abc.jpg"
            foreach ($columns as $column) {
                DB::table($table)->whereNotNull($column)->where($column, 'like', '%/%')->orderBy('id')
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update([$column => basename($row->{$column})]));
            }
        }
    }

    public function down(): void
    {
        $folder = [
            'avatar' => fn ($row) => 'avatars',
            'poster' => fn ($row) => "activities/{$row->id}",
            'venue_photo' => fn ($row) => "activities/{$row->id}",
            'face_photo' => fn ($row) => 'attendance-photos',
            'face_photo_out' => fn ($row) => 'attendance-photos',
        ];

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->whereNotNull($column)->where($column, 'not like', '%/%')->orderBy('id')
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update([$column => $folder[$column]($row).'/'.$row->{$column}]));
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $old => $new) {
                    $blueprint->renameColumn($new, $old);
                }
            });
        }
    }
};
