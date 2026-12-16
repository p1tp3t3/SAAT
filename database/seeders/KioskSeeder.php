<?php

namespace Database\Seeders;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Kiosk;
use App\Models\User;
use App\Support\ActivityFiles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Kiosks of the test activities (ActivitySeeder): two for each, the one most of its check-ins were taken at, and the attendance
 * requests sent at them by ID number at the latest completed activities: approved (they are attendance), rejected with a reason, and
 * waiting for an organizer. Runs after StudentAttendanceSeeder, whose check-ins and sample photos it uses.
 *
 *   php artisan db:seed --class=KioskSeeder
 *
 * Each kiosk has its own pin color (Kiosk::newColor) and, at the activities that started, the place it stood at, for the maps. When the
 * test activities already have kiosks, only the places that are missing are added.
 */
class KioskSeeder extends Seeder
{
    private const KIOSKS = 2;

    /** How many of the latest completed activities have requests, and how many each has of each status. */
    private const ACTIVITIES = 4;

    private const REQUESTS = ['approved' => 3, 'rejected' => 2, 'pending' => 3];

    private const REASONS = [
        'The photo is not clear. Please take it again.',
        'The photo does not show the venue.',
        'The person in the photo does not match the ID number.',
    ];

    public function run(): void
    {
        $activities = ActivitySchedule::whereHas('activityDays', fn ($days) => $days->where('qr_code', 'like', ActivitySeeder::QR_PREFIX.'%'))
            ->with('activityDays', 'series')
            ->orderByStart('desc')
            ->get();

        if ($activities->isEmpty()) {
            $this->command?->warn('KioskSeeder: there are no test activities: skipped.');

            return;
        }
        if (Kiosk::whereIn('activity_schedule_id', $activities->pluck('id'))->exists()) {
            $placed = DB::transaction(fn () => $activities->sum(fn (ActivitySchedule $activity) => $this->placeKiosks($activity)));
            $this->command?->info("KioskSeeder: the test activities already have kiosks; {$placed} got their place on the map.");

            return;
        }

        DB::transaction(function () use ($activities) {
            $activities->each(fn (ActivitySchedule $activity) => $this->addKiosks($activity));

            $students = User::where('email', 'like', 'student%@campustrack.test')->with(['program', 'userProgram', 'enrollments'])->orderBy('email')->get();
            $activities->filter(fn (ActivitySchedule $activity) => $activity->status === 'completed' && ! $activity->isArchived() && $activity->attendances()->exists())
                ->take(self::ACTIVITIES)
                ->each(fn (ActivitySchedule $activity) => $this->addRequests($activity, $students));
        });

        $this->command?->info(sprintf('KioskSeeder: %d kiosks, %d attendance requests.', Kiosk::count(), AttendanceRequest::count()));
    }

    /** Its two kiosks (added with the activity), and which one each check-in was taken at (about 1 in 4 scanned the printed code: none). */
    private function addKiosks(ActivitySchedule $activity): void
    {
        $kiosks = array_map(fn () => $activity->kiosks()->forceCreate([
            'created_at' => $activity->created_at,
        ]), range(1, self::KIOSKS));

        $this->placeKiosks($activity);
        foreach ($kiosks as $index => $kiosk) {
            $activity->attendances()->whereRaw('id % 4 in ('.($index === 0 ? '0, 1' : '2').')')->update(['kiosk_id' => $kiosk->id]);
            $activity->attendances()->whereNotNull('check_out_time')->whereRaw('id % 5 in ('.($index === 0 ? '0, 1' : '2, 3').')')->update(['kiosk_out_id' => $kiosk->id]);
        }
    }

    /** Where its kiosks stood, once a day of it is over: on both sides of the venue's pin. Returns how many had no place yet. */
    private function placeKiosks(ActivitySchedule $activity): int
    {
        $place = $activity->endedDays()->last();
        if ($place?->latitude === null) {
            return 0;
        }

        return $activity->kiosks()->get()->filter(function (Kiosk $kiosk, int $index) use ($place) {
            $side = $index % 2 === 0 ? 1 : -1;
            $away = 1 + intdiv($index, 2);

            return $kiosk->latitude === null && $kiosk->update([
                'latitude' => $place->latitude + $side * $away * 0.0002,
                'longitude' => $place->longitude + $side * $away * 0.00025,
                'accuracy' => 12,
                'located_at' => $place->ends_at,
            ]);
        })->count();
    }

    private function addRequests(ActivitySchedule $activity, Collection $students): void
    {
        $day = $activity->endedDays()->last();
        if (! $day) {
            return;
        }
        $kiosks = $activity->kiosks()->pluck('id');
        $records = $activity->attendances()->whereDate('attendance_date', $day->dateString())->where('session', $day->session)->whereIn('user_id', $students->pluck('id'))->orderBy('id')->get();

        // approved: some of the day's check-ins were made by ID number (no location, unlike a scan)
        $records->whereNotNull('kiosk_id')->take(self::REQUESTS['approved'])->each(function (Attendance $attendance) use ($activity, $day) {
            $this->request($activity, $day, $attendance->user_id, $attendance->kiosk_id, $attendance->check_in_time, $attendance->face_photo, 'approved');
            $attendance->update([
                'latitude' => null, 'longitude' => null, 'accuracy' => null, 'distance_from_event' => null,
                'remarks' => 'Time In by ID number at the kiosk, approved by the organizer.',
            ]);
        });

        // rejected, then waiting: students without a check-in that day, with a sample photo of their own figure
        $photos = fn (User $student) => StudentAttendanceSeeder::samplePhoto('in', $student->id % StudentAttendanceSeeder::SAMPLE_FIGURES);
        $absent = $students->reject(fn (User $student) => $records->contains('user_id', $student->id))
            ->filter(fn (User $student) => $activity->isEligibleOn($student, $day) && Storage::disk('local')->exists(ActivityFiles::logs($activity).'/'.$photos($student)))
            ->take(self::REQUESTS['rejected'] + self::REQUESTS['pending'])
            ->values();

        foreach ($absent as $index => $student) {
            $rejected = $index < self::REQUESTS['rejected'];
            $this->request(
                $activity,
                $day,
                $student->id,
                $kiosks[$index % $kiosks->count()],
                $day->starts_at->copy()->addMinutes($index * 4 - 10),
                $photos($student),
                $rejected ? 'rejected' : 'pending',
                $rejected ? self::REASONS[($activity->id + $index) % count(self::REASONS)] : null,
            );
        }
    }

    private function request(ActivitySchedule $activity, ActivityDay $day, int $userId, int $kioskId, $at, ?string $photo, string $status, ?string $reason = null): void
    {
        // the second kiosk was offline: what it kept arrived later
        $received = $at->copy()->addMinutes($kioskId % self::KIOSKS ? 0 : 25);

        (new AttendanceRequest)->forceFill([
            'client_id' => (string) Str::uuid(),
            'activity_schedule_id' => $activity->id,
            'user_id' => $userId,
            'kiosk_id' => $kioskId,
            'attendance_date' => $day->dateString(),
            'session' => $day->session,
            'mode' => 'time-in',
            'submitted_at' => $at,
            'face_photo' => (string) $photo,
            'status' => $status,
            'reason' => $reason,
            'reviewed_by' => $status === 'pending' ? null : $this->reviewer(),
            'reviewed_at' => $status === 'pending' ? null : $received->copy()->addMinutes(15),
            'created_at' => $received,
            'updated_at' => $received,
        ])->save();
    }

    private function reviewer(): ?int
    {
        return once(fn () => User::query()->withRole('Activity Organizer')->value('id'));
    }
}
