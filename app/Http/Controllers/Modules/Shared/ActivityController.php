<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\StoreActivityRequest;
use App\Http\Requests\Modules\Shared\UpdateActivityRequest;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Http\Resources\Modules\Shared\CalendarLegendResource;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\ActivityImageService;
use App\Support\Present;
use App\Support\TermFilter;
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

    /** The activities (?view=archived: the archived ones instead). */
    public function index(Request $request): Response
    {
        // administrators and activity organizers see every activity; program heads the ones they created
        $seesAll = Activity::visibleToStaff($request->user());
        $archived = $request->query('view') === 'archived';
        $mine = fn ($query) => $query->when(! $seesAll, fn ($scoped) => $scoped->where('organizer_id', $request->user()->id));

        $term = TermFilter::fromRequest($request);
        $activities = Activity::with('organizer')
            ->withCount('attendances')
            ->tap($mine)
            ->tap(fn ($query) => $term->activities($query))
            ->when($archived, fn ($query) => $query->archived(), fn ($query) => $query->notArchived())
            ->latest($archived ? 'archived_at' : 'created_at')
            ->get();

        foreach ($activities as $activity) {
            $this->syncStatusBySchedule($activity);
        }

        return Inertia::render('Shared/Activities/Index', [
            'activities' => ActivityResource::many($activities),
            'view' => $archived ? 'archived' : 'active',
            'archivedCount' => Activity::query()->tap($mine)->archived()->count(),
            'scheduleActivities' => $this->scheduleActivities(),
            'programs' => $this->programOptions(),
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

    /** The full-page create form (?date=Y-m-d: it starts on that date). */
    public function create(Request $request): Response
    {
        $date = (string) $request->query('date', '');

        return Inertia::render('Shared/Activities/Create', [
            'programs' => $this->programOptions(),
            'scheduleActivities' => $this->scheduleActivities(),
            'initialDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false && $date >= now()->toDateString() ? $date : null,
        ]);
    }

    public function store(StoreActivityRequest $request, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $validated['program_scope'] = $validated['program_scope'] ?? 'all';

        $validated['organizer_id'] = $request->user()->id;
        $validated['check_in_window_minutes'] = $validated['check_in_window_minutes'] ?? 30;
        $validated['check_out_window_minutes'] = $validated['check_out_window_minutes'] ?? 30;
        $validated['year_levels'] = $this->yearLevels($validated);

        $activity = DB::transaction(function () use ($validated, $request, $images) {
            $activity = Activity::create($this->activityAttributes($validated));
            $activity->syncPrograms($validated['program_ids'] ?? []);
            $activity->syncSchedule($images->withVenuePhotos($activity, $request->scheduleDays(), []));

            return $activity;
        });
        $images->syncPoster($activity, $request);

        return $this->done(redirect()->route('admin.activities.index'), 'Activity created successfully!', ['activity' => ['id' => $activity->getRouteKey()]], 201);
    }

    public function show(Activity $activity): Response
    {
        $this->authorizeActivityView($activity);

        $activity = $this->syncStatusBySchedule($activity);
        $activity->load('organizer');

        // the attendance (its count and log): activity organizers and program heads, not administrators
        $seesAttendance = request()->user()->seesAttendance();
        $attendanceLogs = $seesAttendance
            ? Attendance::where('activity_id', $activity->id)->with('user')->latest('check_in_time')->get()
            : collect();

        return Inertia::render('Shared/Activities/Show', [
            'activity' => ActivityResource::one($activity, [
                'qr_generated' => $this->qrGenerated($activity),
                'attendances_count' => $seesAttendance ? $activity->attendances()->count() : null,
                'countdown' => $this->countdownText($activity),
            ]),
            'attendanceLogs' => $seesAttendance ? AttendanceLogResource::many($attendanceLogs) : null,
            'programs' => $this->programOptions(),
            'scheduleActivities' => $this->scheduleActivities($activity->id),
        ]);
    }

    public function edit(Activity $activity): Response
    {
        $this->authorizeOrganizerAccess($activity);

        return Inertia::render('Shared/Activities/Edit', [
            'activity' => ActivityResource::one($activity),
            'programs' => $this->programOptions(),
            'scheduleActivities' => $this->scheduleActivities($activity->id),
        ]);
    }

    public function update(UpdateActivityRequest $request, Activity $activity, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $validated['program_scope'] = $validated['program_scope'] ?? $activity->program_scope ?? 'all';
        $validated['check_in_window_minutes'] = $validated['check_in_window_minutes'] ?? $activity->check_in_window_minutes ?? 30;
        $validated['check_out_window_minutes'] = $validated['check_out_window_minutes'] ?? $activity->check_out_window_minutes ?? 30;
        $validated['year_levels'] = $this->yearLevels($validated);

        // the venue photos the days had (a day keeps its photo unless it is replaced or removed)
        $previousPhotos = $activity->days()->mapWithKeys(fn ($day) => [$day->dateString() => $day->venue_photo])->all();

        DB::transaction(function () use ($activity, $validated, $request, $images, $previousPhotos) {
            $activity->update($this->activityAttributes($validated));
            $activity->syncPrograms($validated['program_ids'] ?? []);
            $activity->syncSchedule($images->withVenuePhotos($activity, $request->scheduleDays(), $previousPhotos));
        });
        $images->deleteUnusedVenuePhotos($activity, array_values($previousPhotos));
        $images->syncPoster($activity, $request);

        return $this->done(redirect()->route('admin.activities.show', $activity), 'Activity updated successfully!', ['activity' => ['id' => $activity->getRouteKey()]]);
    }

    /**
     * Deletes the activity, or archives it when data is linked to it (attendance records): those stay in the
     * reports, analytics and attendance history, and the activity is hidden and closed to attendance.
     */
    public function destroy(Activity $activity, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizerAccess($activity);

        $records = $activity->attendances()->count();
        if ($records > 0) {
            $activity->update(['archived_at' => $activity->archived_at ?? now()]);

            return $this->done(
                redirect()->route('admin.activities.index'),
                "Activity archived: it has {$records} attendance ".($records === 1 ? 'record' : 'records').', which are kept for reports and history.',
                ['archived' => true],
            );
        }

        $images->deleteAll($activity);
        $activity->delete();

        return $this->done(redirect()->route('admin.activities.index'), 'Activity deleted successfully!', ['archived' => false]);
    }

    /** Brings an archived activity back to the activity lists. */
    public function restore(Activity $activity): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizerAccess($activity);

        $activity->update(['archived_at' => null]);

        return $this->done(back(), 'Activity restored.');
    }

    /*
     * Status changes are made to one day (?day=Y-m-d; else the day that applies now): each day has its own status.
     * Cancelling without a day cancels every day that has not been completed.
     */

    public function activate(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'active', 'activated!');
    }

    public function forceStart(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'active', 'force started successfully!');
    }

    public function forceStop(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'completed', 'force stopped successfully!');
    }

    public function complete(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'completed', 'marked as completed!');
    }

    public function cancel(Request $request, Activity $activity): RedirectResponse|JsonResponse
    {
        return $this->setStatus($request, $activity, 'cancelled', 'cancelled!');
    }

    /** Sets the status of one day (or, cancelling the whole activity, of each day not completed yet). */
    protected function setStatus(Request $request, Activity $activity, string $status, string $done): RedirectResponse|JsonResponse
    {
        $this->authorizeOrganizerAccess($activity);

        if ($request->filled('day')) {
            $day = $activity->days()->first(fn ($item) => $item->dateString() === (string) $request->input('day'));
            abort_unless($day, 404);
            $days = collect([$day]);
        } elseif ($status === 'cancelled') {
            $days = $activity->days()->reject(fn ($day) => $day->status === 'completed');
        } else {
            $days = collect([$activity->placeDay()])->filter();
        }

        $days->each(fn ($day) => $day->update(['status' => $status]));
        $activity->unsetRelation('schedules');

        // "Day 2 (Dec 03) cancelled!" for one day of several, else "Activity cancelled!"
        $label = $days->count() === 1 ? $activity->dayLabel($days->first()) : null;

        return $this->done(back(), ($label ?? 'Activity').' '.$done, [
            'status' => $activity->status,
            'days' => $days->map(fn ($day) => ['date' => $day->dateString(), 'status' => $status])->values(),
        ]);
    }

    protected function countdownText(Activity $activity): ?string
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

    /** The programs an activity can be opened to (a program head: only the programs they hold). */
    protected function programOptions(): array
    {
        $user = auth()->user();

        return ProgramResource::many(Program::notArchived()
            ->when($user?->organizesForOwnProgramsOnly(), fn ($query) => $query->whereIn('id', $user->headedProgramIds()))
            ->orderBy('abbreviation')
            ->get());
    }

    /** The year levels the activity is limited to (all or specific programs), sorted; null for every year level. */
    private function yearLevels(array $validated): ?array
    {
        if (empty($validated['year_levels'])) {
            return null;
        }

        $levels = array_values(array_unique(array_map('intval', $validated['year_levels'])));
        sort($levels);

        return $levels;
    }

    /**
     * An activity's poster or a day's venue photo (?day=Y-m-d; else the day whose place applies now), for anyone
     * signed in who can see the activity (staff, a program head of one of its programs, or a participant it is open to).
     */
    public function image(Request $request, Activity $activity, string $kind, ActivityImageService $images): BinaryFileResponse
    {
        abort_unless(in_array($kind, ActivityImageService::KINDS, true), 404);

        $user = $request->user();
        $allowed = $user->hasRole(['Administrator', 'Activity Organizer'])
            || (int) $activity->organizer_id === (int) $user->id
            || ($user->hasRole('Program Head') && Activity::query()->forPrograms($user->headedProgramIds())->whereKey($activity->id)->exists())
            || $activity->isEligibleFor($user);
        abort_unless($allowed, 403);

        $day = $kind === 'venue' && $request->filled('day')
            ? $activity->days()->first(fn ($item) => $item->dateString() === (string) $request->query('day'))
            : null;
        $path = $images->path($activity, $kind, $day);
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * The activity's own columns from the form (its programs are saved in activity_program, its dates and
     * places with its days, and the images are files).
     */
    private function activityAttributes(array $validated): array
    {
        return collect($validated)->only([
            'title', 'description', 'organizer_id', 'program_scope', 'year_levels',
        ])->all();
    }
}
