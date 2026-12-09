<?php

namespace App\Services;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Support\ActivityFiles;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * An activity's images: its poster (activity_schedules.poster) and a venue photo per day (activity_days.venue_photo;
 * days held at the same place share one file). Stored on the private "local" disk in the activity's
 * folder (App\Support\ActivityFiles); the database keeps only the file names. Served by ActivityController::image.
 */
class ActivityImageService
{
    /** The kinds of image (the image route's {kind}). */
    public const KINDS = ['poster', 'venue'];

    private const DISK = 'local';

    /** Saves a newly uploaded poster, or removes it when the form asked to (the old file is deleted). */
    public function syncPoster(ActivitySchedule $activity, Request $request): void
    {
        if ($request->hasFile('poster')) {
            $this->delete($activity->imagePath($activity->poster));
            $activity->poster = $this->store($activity, $request->file('poster'));
        } elseif ($request->boolean('remove_poster')) {
            $this->delete($activity->imagePath($activity->poster));
            $activity->poster = null;
        }

        $activity->save();
    }

    /**
     * The days to save, each with its venue photo's file name: a new upload is stored (one upload shared by
     * several days is stored once), a removed photo is cleared, and otherwise the day keeps the photo it had
     * ($previous: the activity's venue photos before the change, by slot; a new time slot of a day gets that day's photo).
     *
     * @param  array<int, array<string, mixed>>  $days  each with venue_photo_upload (UploadedFile|null) and remove_venue_photo (bool)
     * @param  array<string, string|null>  $previous
     * @return array<int, array<string, mixed>>
     */
    public function withVenuePhotos(ActivitySchedule $activity, array $days, array $previous): array
    {
        $stored = [];
        // days at the same place: a day new to the schedule takes the shared photo
        $shared = collect($previous)->filter()->first();

        return array_map(function (array $day) use ($activity, $previous, $shared, &$stored) {
            $upload = $day['venue_photo_upload'] ?? null;
            $remove = (bool) ($day['remove_venue_photo'] ?? false);
            $sharedPlace = (bool) ($day['shared_place'] ?? false);
            unset($day['venue_photo_upload'], $day['remove_venue_photo'], $day['shared_place']);

            if ($upload instanceof UploadedFile) {
                $key = spl_object_id($upload);
                $day['venue_photo'] = $stored[$key] ??= $this->store($activity, $upload);
            } elseif ($remove) {
                $day['venue_photo'] = null;
            } else {
                $slot = ActivityDay::slotOf($day['date'], $day['session'] ?? null);
                $day['venue_photo'] = match (true) {
                    $sharedPlace => $shared,
                    array_key_exists($slot, $previous) => $previous[$slot],
                    default => collect($previous)->first(fn ($photo, string $key) => str_starts_with($key, $day['date'])),
                };
            }

            return $day;
        }, $days);
    }

    /** Deletes the venue photo files ($filenames) no day of the activity uses any more. */
    public function deleteUnusedVenuePhotos(ActivitySchedule $activity, array $filenames): void
    {
        $used = $activity->days()->pluck('venue_photo')->filter()->all();

        foreach (array_unique(array_diff(array_filter($filenames), $used)) as $filename) {
            $this->delete($activity->imagePath($filename));
        }
    }

    /** Deletes all its images, and its folder (when the activity is deleted). */
    public function deleteAll(ActivitySchedule $activity): void
    {
        $this->delete($activity->imagePath($activity->poster));
        foreach ($activity->days()->pluck('venue_photo')->filter()->unique() as $filename) {
            $this->delete($activity->imagePath($filename));
        }
        ActivityFiles::removeEmpty($activity);
    }

    /** The file of an image on disk (the venue photo of $day, or of the day whose place applies now), or null. */
    public function path(ActivitySchedule $activity, string $kind, ?ActivityDay $day = null): ?string
    {
        $path = $activity->imagePath(self::filename($activity, $kind, $day));

        return $path && Storage::disk(self::DISK)->exists($path) ? Storage::disk(self::DISK)->path($path) : null;
    }

    /**
     * URL of an image (with its file name, so a replaced image is not served from the browser cache), or null
     * when there is none or its file is missing (the pages then show their "no image" placeholder).
     * A venue photo is $day's (by default the day whose place applies now).
     */
    public static function url(ActivitySchedule $activity, string $kind, ?ActivityDay $day = null): ?string
    {
        $day = $kind === 'venue' ? ($day ?? $activity->placeDay()) : null;
        $filename = self::filename($activity, $kind, $day);
        $path = $activity->imagePath($filename);

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return route('activities.image', ['activity' => $activity, 'kind' => $kind, ...($day ? ['day' => $day->slot()] : []), 'v' => $filename]);
    }

    private static function filename(ActivitySchedule $activity, string $kind, ?ActivityDay $day): ?string
    {
        return match ($kind) {
            'poster' => $activity->poster,
            'venue' => ($day ?? $activity->placeDay())?->venue_photo,
            default => null,
        };
    }

    /** Stores an upload in the activity's folder; returns its file name. */
    private function store(ActivitySchedule $activity, UploadedFile $file): string
    {
        return basename($file->store(ActivityFiles::pics($activity), self::DISK));
    }

    private function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
