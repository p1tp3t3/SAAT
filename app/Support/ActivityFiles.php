<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where the activities' files are kept on the "local" disk: one folder per activity, named after its activity number and title,
 * and in it one for each of its schedules (App\Models\ActivitySchedule), named after its number.
 *
 *   activities/ACT-2026-1208-01-General Assembly/2026-12-15-01/pics             its poster and venue photos
 *   activities/ACT-2026-1208-01-General Assembly/2026-12-15-01/attendance-logs  the students' Time In and Time Out photos
 *
 * The database keeps only the file names.
 */
class ActivityFiles
{
    public const ROOT = 'activities';

    public const PICS = 'pics';

    public const LOGS = 'attendance-logs';

    /** Where the check-in photos were before: directly in it, then in a folder per activity (organize moves them). */
    public const OLD_PHOTOS = 'attendance-photos';

    /** The folder of the activity, with those of its schedules: the one it has (also under an earlier title), else the one to make. */
    public static function seriesDirectory(Activity $series): string
    {
        $named = self::ROOT.'/'.self::name($series);
        if (Storage::disk('local')->directoryExists($named)) {
            return $named;
        }

        return self::existing($series) ?? $named;
    }

    /** The schedule's folder: the one it has (also under an earlier date), else the one to make. */
    public static function directory(ActivitySchedule $activity): string
    {
        $parent = self::seriesDirectory($activity->series);
        $named = $parent.'/'.$activity->schedule_no;
        if (Storage::disk('local')->directoryExists($named)) {
            return $named;
        }

        return self::scheduleFolder($activity, $parent) ?? $named;
    }

    /** Makes the schedule's folder, with its two folders (a folder left with the same numbers is used, with its names). */
    public static function make(ActivitySchedule $activity): void
    {
        self::renameSeries($activity->series);
        self::rename($activity);
        foreach ([self::PICS, self::LOGS] as $folder) {
            Storage::disk('local')->makeDirectory(self::directory($activity).'/'.$folder);
        }
    }

    /** The folder of its poster and venue photos. */
    public static function pics(ActivitySchedule $activity): string
    {
        return self::directory($activity).'/'.self::PICS;
    }

    /** The folder of its check-in photos. */
    public static function logs(ActivitySchedule $activity): string
    {
        return self::directory($activity).'/'.self::LOGS;
    }

    /** The path of a poster or venue photo. */
    public static function pic(ActivitySchedule $activity, string $filename): string
    {
        return self::locate(self::pics($activity), basename($filename), fn () => [self::unsorted($activity, self::PICS), self::oldPics($activity)]);
    }

    /** The path of a check-in photo. */
    public static function log(Attendance $attendance, string $filename): string
    {
        $activity = $attendance->activity;

        return $activity
            ? self::locate(self::logs($activity), basename($filename), fn () => [self::unsorted($activity, self::LOGS), self::oldLogs($activity), self::OLD_PHOTOS])
            : self::OLD_PHOTOS.'/'.basename($filename);
    }

    /** The activity's title changed: so does its folder's name. If it cannot be renamed, its files are still found (seriesDirectory). */
    public static function renameSeries(Activity $series): void
    {
        self::move(self::existing($series), self::ROOT.'/'.self::name($series));
    }

    /** The schedule's first date changed: so does its number, and its folder's name (else its files are still found: directory). */
    public static function rename(ActivitySchedule $activity): void
    {
        $parent = self::seriesDirectory($activity->series);
        self::move(self::scheduleFolder($activity, $parent), $parent.'/'.$activity->schedule_no);
    }

    private static function move(?string $current, string $named): void
    {
        $disk = Storage::disk('local');
        if ($current === null || $current === $named) {
            return;
        }

        try {
            // (only the capitals changed: the same folder on Windows, so by way of another name)
            if (Str::lower($current) === Str::lower($named)) {
                $disk->move($current, $current.'~');
                $current .= '~';
            }
            $disk->move($current, $named);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Removes the schedule's folder once it has no files left (it was deleted), and its activity's when it was the only one. */
    public static function removeEmpty(ActivitySchedule $activity): void
    {
        $parent = self::seriesDirectory($activity->series);
        self::deleteIfEmpty(self::directory($activity));
        if (Storage::disk('local')->directories($parent) === []) {
            self::deleteIfEmpty($parent);
        }
    }

    /** Copies a picture of a schedule to another one's folder; its file name there, or null when it is missing. */
    public static function copyPic(ActivitySchedule $from, ?string $filename, ActivitySchedule $to): ?string
    {
        $path = $filename ? self::pic($from, $filename) : null;

        return $path && Storage::disk('local')->exists($path) && self::copy($path, self::pics($to)) ? basename($path) : null;
    }

    /**
     * Moves the files saved in the earlier places into their schedule's folder. A photo used by several activities (the sample
     * photos) is copied to each. A file is only taken out of the old place once it is in the new one; one no record uses is
     * left where it is. Every schedule gets its folder. Returns how many were moved.
     */
    public static function organize(): int
    {
        $disk = Storage::disk('local');
        $shared = collect($disk->files(self::OLD_PHOTOS))->keyBy(fn (string $path) => basename($path));
        $copied = [];
        $failed = [];
        $moved = 0;

        ActivitySchedule::query()->withoutEagerLoads()->each(function (ActivitySchedule $activity) use ($disk, $shared, &$copied, &$failed, &$moved) {
            self::make($activity);
            $folders = [
                [self::unsorted($activity, self::PICS), self::PICS],
                [self::unsorted($activity, self::LOGS), self::LOGS],
                [self::oldPics($activity), self::PICS],
                [self::oldLogs($activity), self::LOGS],
            ];
            foreach ($folders as [$from, $to]) {
                foreach ($from ? $disk->files($from) : [] as $path) {
                    if (self::copy($path, self::directory($activity).'/'.$to) && $disk->delete($path)) {
                        $moved++;
                    }
                }
                if ($from) {
                    self::deleteIfEmpty($from);
                }
            }

            if ($shared->isNotEmpty()) {
                foreach (self::photosOf($activity)->filter(fn (string $name) => $shared->has($name)) as $name) {
                    self::copy($shared[$name], self::logs($activity)) ? $copied[$name] = true : $failed[$name] = true;
                }
            }
        });

        $done = array_keys(array_diff_key($copied, $failed));
        $disk->delete(array_map(fn (string $name) => $shared[$name], $done));
        self::deleteIfEmpty(self::OLD_PHOTOS);

        return $moved + count($done);
    }

    /** "ACT-2026-1208-01-General Assembly": the title without the characters a folder name cannot have. */
    private static function name(Activity $series): string
    {
        $title = Str::of(Str::ascii($series->title))->replaceMatches('/[^A-Za-z0-9 _()&,\'-]+/', ' ')->squish()->limit(60, '')->trim()->toString();

        return $series->activity_number.($title === '' ? '' : '-'.$title);
    }

    /** The folder the activity has in $root, by its activity number. */
    private static function existing(Activity $series, string $root = self::ROOT): ?string
    {
        return collect(Storage::disk('local')->directories($root))
            ->first(fn (string $path) => basename($path) === $series->activity_number || str_starts_with(basename($path), $series->activity_number.'-'));
    }

    /** The folder the schedule has in its activity's, by which schedule it is (the date may be an earlier one). */
    private static function scheduleFolder(ActivitySchedule $activity, string $parent): ?string
    {
        return collect(Storage::disk('local')->directories($parent))
            ->first(fn (string $path) => preg_match('/^\d{4}-\d{2}-\d{2}-(\d+)$/', basename($path), $match) && (int) $match[1] === $activity->sequence);
    }

    /** Where its files were before the activities had schedules: directly in the activity's folder (then its only schedule). */
    private static function unsorted(ActivitySchedule $activity, string $folder): ?string
    {
        return $activity->sequence === 1 ? self::seriesDirectory($activity->series).'/'.$folder : null;
    }

    /** Where its check-in photos were before that: attendance-photos/{its activity's folder}. */
    private static function oldLogs(ActivitySchedule $activity): ?string
    {
        return $activity->sequence === 1 ? self::existing($activity->series, self::OLD_PHOTOS) : null;
    }

    /** Where its poster and venue photos were before: activities/{id}. */
    private static function oldPics(ActivitySchedule $activity): string
    {
        return self::ROOT.'/'.$activity->id;
    }

    /** The file in $directory, or in one of the earlier places when it was not moved yet. */
    private static function locate(string $directory, string $filename, callable $earlier): string
    {
        $disk = Storage::disk('local');
        $path = $directory.'/'.$filename;
        if ($disk->exists($path)) {
            return $path;
        }

        return collect($earlier())->filter()->map(fn (string $folder) => $folder.'/'.$filename)->first(fn (string $old) => $disk->exists($old)) ?? $path;
    }

    /** The file names of its check-in photos. */
    private static function photosOf(ActivitySchedule $activity): Collection
    {
        return $activity->attendances()->get(['face_photo', 'face_photo_out'])
            ->flatMap(fn (Attendance $attendance) => [$attendance->face_photo, $attendance->face_photo_out])
            ->filter()->map(fn (string $name) => basename($name))->unique();
    }

    /** Copies a file into $directory; whether the whole file is there. */
    private static function copy(string $path, string $directory): bool
    {
        $disk = Storage::disk('local');
        $to = $directory.'/'.basename($path);
        $there = fn () => $disk->exists($to) && $disk->size($to) === $disk->size($path);

        return $there() || ($disk->copy($path, $to) && $there());
    }

    private static function deleteIfEmpty(string $directory): void
    {
        $disk = Storage::disk('local');
        if ($disk->directoryExists($directory) && $disk->allFiles($directory) === []) {
            $disk->deleteDirectory($directory);
        }
    }
}
