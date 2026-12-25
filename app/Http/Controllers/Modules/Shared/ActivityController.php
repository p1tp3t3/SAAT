<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\StoreActivityRequest;
use App\Http\Requests\Modules\Shared\UpdateActivityRequest;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\ActivitySeriesResource;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Http\Resources\Modules\Shared\CalendarLegendResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use App\Services\ActivityImageService;
use App\Support\ActivityFiles;
use App\Support\Notifications;
use App\Support\Present;
use App\Support\TermFilter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ActivityController extends Controller
{
    use ManagesActivities;

    /**
     * The activities (?view=archived: the archived ones instead), each with its schedules summed up; on the calendar, the
     * schedules themselves.
     */
    public function index(Request $request): Response
    {
        $archived = $request->query('view') === 'archived';
        // administrators and activity organizers see every activity (on the calendar; see below for the list); program heads the ones they created
        $mine = fn ($query) => $query->when(! ActivitySchedule::visibleToStaff($request->user()), fn ($scoped) => $scoped->where('organizer_id', $request->user()->id));

        $term = TermFilter::fromRequest($request);
        $series = Activity::query()
            ->with(['organizer.roles', 'schedules' => fn ($query) => $query->with('organizer')->withCount('attendances')])
            ->tap($mine)
            ->when($archived, fn ($query) => $query->archived(), fn ($query) => $query->notArchived())
            // with a schedule in the school year / semester
            ->when($term->active(), fn ($query) => $query->whereHas('schedules', fn ($activities) => $term->activities($activities)))
            ->latest($archived ? 'archived_at' : 'created_at')->latest('id')
            ->get();
        // the one created or given a new schedule last comes first
        if (! $archived) {
            $series = $series->sortByDesc(fn (Activity $item) => $item->schedules->max('created_at') ?? $item->created_at)->values();
        }

        $series->each(fn (Activity $item) => $item->schedules->each(fn (ActivitySchedule $activity) => $this->syncStatusBySchedule($activity)));
        $activities = $term->filterActivities($series->flatMap->schedules)->sortByDesc('created_at')->values();

        // an activity organizer's list leaves out the program heads' activities (they cannot manage them); the calendar keeps them
        $user = $request->user();
        if ($user->hasRole('Activity Organizer') && ! $user->hasRole('Administrator')) {
            $series = $series->reject(fn (Activity $item) => (int) $item->organizer_id !== (int) $user->id && $item->organizer?->hasRole('Program Head'))->values();
        }

        return Inertia::render('Shared/Activities/Index', [
            'series' => ActivitySeriesResource::many($series),
            'activities' => ActivityResource::many($activities),
            'view' => $archived ? 'archived' : 'active',
            'legend' => $this->calendarLegend(),
            ...$term->props(),
        ]);
    }

    /**
     * The calendar's legend, by role (no names): administrators and activity organizers, each with their colours, then
     * every program head on their own (labelled with the programs they head), as each has a colour of their own.
     */
    private function calendarLegend(): array
    {
        $staff = User::query()->where('activate', true)->with(['roles', 'headedPrograms'])
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['Administrator', 'Activity Organizer', 'Program Head']))
            ->get();
        $byRole = $staff->groupBy(fn (User $user) => $user->primaryRoleName());

        $legend = collect(['Administrator', 'Activity Organizer'])
            ->filter(fn (string $role) => $byRole->has($role))
            ->map(fn (string $role) => ['key' => $role, 'role' => $role, 'label' => null, 'colors' => $byRole[$role]->map->displayColor()->unique()->values()->all()]);

        $heads = collect(CalendarLegendResource::many($byRole['Program Head'] ?? collect()))->sortBy('label');

        return $legend->concat($heads)->values()->all();
    }

    public function store(StoreActivityRequest $request, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $validated['program_scope'] = $validated['program_scope'] ?? 'all';

        // another schedule of an activity is its organizer's (an administrator can add one)
        $series = $request->series();
        $validated['organizer_id'] = $series?->organizer_id ?? $request->user()->id;
        $validated['activity_id'] = $series?->id;
        $latest = $series?->schedules()->first();
        $validated['check_in_window_minutes'] = $validated['check_in_window_minutes'] ?? 30;
        $validated['check_out_window_minutes'] = $validated['check_out_window_minutes'] ?? 30;
        $validated['year_levels'] ??= [];

        // (tried again when another one got the same number at the same moment)
        $venuePhoto = null;
        $activity = retry(3, fn () => DB::transaction(function () use ($validated, $request, $images, $latest, &$venuePhoto) {
            $activity = ActivitySchedule::create($this->activityAttributes($validated));
            $activity->syncPrograms($validated['program_ids'] ?? []);
            $activity->syncSections($request->sharedSectionIds());
            // the form starts with the place of its latest schedule: with its photo
            $venuePhoto = $latest ? ActivityFiles::copyPic($latest, $latest->placeDay()?->venue_photo, $activity) : null;
            $activity->syncSchedule($images->withVenuePhotos($activity, $request->scheduleDays(), array_filter(['latest' => $venuePhoto])));

            return $activity;
        }), 50, fn ($exception) => $exception instanceof UniqueConstraintViolationException);
        $images->deleteUnusedVenuePhotos($activity, [$venuePhoto]);
        $images->syncPoster($activity, $request);

        return $this->done(
            $series ? redirect()->route('activities.series.show', $series) : redirect()->route('activities.index'),
            $series ? "{$activity->schedule_title} ({$activity->schedule_no}) added!" : 'Activity created successfully!',
            ['activity' => ['id' => $activity->getRouteKey()]],
            201,
        );
    }

    public function show(ActivitySchedule $activity): Response
    {
        $this->authorizeActivityView($activity);

        $activity = $this->syncStatusBySchedule($activity);
        $activity->load('organizer');

        // the attendance (its count and log): the one who created it (an administrator's: the activity organizers)
        $seesAttendance = (bool) $activity->series?->attendanceSeenBy(request()->user());
        $attendanceLogs = $seesAttendance
            ? Attendance::forActivity($activity)->with(['user', Attendance::KIOSK])->latestTimeIn()->get()
            : collect();

        return Inertia::render('Shared/Activities/Show', [
            'activity' => ActivityResource::one($activity, [
                'qr_generated' => $this->qrGenerated($activity),
                'has_attendance' => $activity->attendances()->exists(),
                'countdown' => $this->countdownText($activity),
            ]),
            'attendanceLogs' => $seesAttendance ? AttendanceLogResource::many($attendanceLogs) : null,
            'programs' => $this->programOptions(),
            'scheduleActivities' => $this->scheduleActivities($activity->id),
            'kiosks' => $this->kioskOptions($activity->organizer_id),
        ]);
    }

    public function edit(ActivitySchedule $activity): Response
    {
        $this->authorizeOrganizerAccess($activity);

        return Inertia::render('Shared/Activities/Edit', [
            'activity' => ActivityResource::one($activity),
            'programs' => $this->programOptions(),
            'scheduleActivities' => $this->scheduleActivities($activity->id),
            'kiosks' => $this->kioskOptions($activity->organizer_id),
        ]);
    }

    public function update(UpdateActivityRequest $request, ActivitySchedule $activity, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $validated['program_scope'] = $validated['program_scope'] ?? $activity->program_scope ?? 'all';
        $validated['check_in_window_minutes'] = $validated['check_in_window_minutes'] ?? $activity->check_in_window_minutes ?? 30;
        $validated['check_out_window_minutes'] = $validated['check_out_window_minutes'] ?? $activity->check_out_window_minutes ?? 30;
        $validated['year_levels'] ??= [];

        // the days still to come, as the students see them (they are told when these change)
        $upcoming = Notifications::upcomingSchedule($activity);
        // the venue photos the days had (a day keeps its photo unless it is replaced or removed)
        $previousPhotos = $activity->days()->mapWithKeys(fn ($day) => [$day->slot() => $day->venue_photo])->all();

        DB::transaction(function () use ($activity, $validated, $request, $images, $previousPhotos) {
            $activity->update($this->activityAttributes($validated));
            $activity->syncPrograms($validated['program_ids'] ?? []);
            // (its sections are set again with its students)
            if ($request->has('section_ids') || $request->has('program_scope')) {
                $activity->syncSections($request->sharedSectionIds());
            }
            $activity->syncSchedule($images->withVenuePhotos($activity, $request->scheduleDays(), $previousPhotos));
        });
        $images->deleteUnusedVenuePhotos($activity, array_values($previousPhotos));
        $images->syncPoster($activity, $request);
        Notifications::activityChanged($activity, $upcoming);

        return $this->done(redirect()->route('activities.show', $activity), 'Activity updated successfully!', ['activity' => ['id' => $activity->getRouteKey()]]);
    }

    /** Deletes the schedule. One with attendance records is kept: its activity can be archived (ActivitySeriesController). */
    public function destroy(ActivitySchedule $activity, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizerAccess($activity);

        $records = $activity->attendances()->count();
        if ($records > 0) {
            return $this->failed("This schedule has {$records} attendance ".($records === 1 ? 'record' : 'records').', so it cannot be deleted. Archive the activity if it is no longer used.');
        }

        $images->deleteAll($activity);
        $activity->delete();

        return $this->done(redirect()->route('activities.series.show', $activity->series), "Schedule {$activity->schedule_no} deleted.");
    }

    /*
     * Status changes are made to one day (?day=its slot; else the day that applies now): each day has its own status.
     * Cancelling without a day cancels every day that has not been completed.
     */

    public function activate(Request $request, ActivitySchedule $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'active', 'activated!');
    }

    public function forceStart(Request $request, ActivitySchedule $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'active', 'force started successfully!');
    }

    public function forceStop(Request $request, ActivitySchedule $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'completed', 'force stopped successfully!');
    }

    public function complete(Request $request, ActivitySchedule $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'completed', 'marked as completed!');
    }

    public function cancel(Request $request, ActivitySchedule $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'cancelled', 'cancelled!');
    }

    /** Sets the status of one day (or, cancelling the whole activity, of each day not completed yet). */
    protected function setStatus(Request $request, ActivitySchedule $activity, string $status, string $done): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizerAccess($activity);

        if ($request->filled('day')) {
            $day = $activity->dayOfSlot((string) $request->input('day'));
            abort_unless($day, 404);
            $days = collect([$day]);
        } elseif ($status === 'cancelled') {
            $days = $activity->days()->reject(fn ($day) => $day->status === 'completed');
        } else {
            $days = collect([$activity->placeDay()])->filter();
        }

        $days->each(fn ($day) => $day->update(['status' => $status]));
        $activity->unsetRelation('activityDays');
        if ($status === 'cancelled') {
            Notifications::activityCancelled($activity, $days);
        }

        // "Day 2 (Dec 03) cancelled!" for one day of several, else "Activity cancelled!"
        $label = $days->count() === 1 ? $activity->dayLabel($days->first()) : null;

        return $this->done(back(), ($label ?? 'Activity').' '.$done, [
            'status' => $activity->status,
            'days' => $days->map(fn ($day) => ['date' => $day->dateString(), 'slot' => $day->slot(), 'status' => $status])->values(),
        ]);
    }

    protected function countdownText(ActivitySchedule $activity): ?string
    {
        if (! $activity->end_date) {
            return null;
        }

        $now = now()->timezone(config('app.timezone'));
        $end = $activity->end_date->copy()->timezone(config('app.timezone'));

        return match (true) {
            $activity->status === 'active' && $now->lt($end) => 'Ends in '.$this->formatRemaining($now->diff($end)),
            $activity->status === 'active' => 'Ended',
            $activity->status === 'pending' => 'Starts at '.Present::date($activity->start_date, 'M d, Y h:i A'),
            $activity->status === 'completed' => 'Completed on '.Present::date($activity->end_date, 'M d, Y h:i A'),
            default => null,
        };
    }

    protected function formatRemaining(\DateInterval $diff): string
    {
        return ($diff->d > 0 ? $diff->d.'d ' : '').sprintf('%02d:%02d:%02d', $diff->h, $diff->i, $diff->s);
    }

    /**
     * An activity's poster or a day's venue photo (?day=its slot; else the day whose place applies now), for anyone
     * signed in who can see the activity (staff, a program head of one of its programs, or a student it is open to).
     */
    public function image(Request $request, ActivitySchedule $activity, string $kind, ActivityImageService $images): BinaryFileResponse
    {
        abort_unless(in_array($kind, ActivityImageService::KINDS, true), 404);

        $user = $request->user();
        $allowed = $user->hasRole(['Administrator', 'Activity Organizer'])
            || (int) $activity->organizer_id === (int) $user->id
            || ($user->hasRole('Program Head') && ActivitySchedule::query()->forPrograms($user->headedProgramIds())->whereKey($activity->id)->exists())
            || $activity->isEligibleFor($user);
        abort_unless($allowed, 403);

        $day = $kind === 'venue' && $request->filled('day')
            ? $activity->dayOfSlot((string) $request->query('day'))
            : null;
        $path = $images->path($activity, $kind, $day);
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * The schedule's own values from the form, with its activity's title and organizer (its programs are saved in activity_schedule_program, its dates and
     * places with its days, and the images are files).
     */
    private function activityAttributes(array $validated): array
    {
        return collect($validated)->only([
            'title', 'schedule_title', 'description', 'organizer_id', 'program_scope', 'year_levels', 'activity_id',
        ])->all();
    }
}
