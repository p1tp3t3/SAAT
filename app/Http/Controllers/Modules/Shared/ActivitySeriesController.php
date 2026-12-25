<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Shared\ActivitySeriesRequest;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\ActivitySeriesResource;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Services\ActivityImageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A reusable activity: its schedules (each time it is held), archiving it once it is no longer used, and deleting one that has no
 * attendance. A new one has only its title; a schedule is added with ActivityController::store.
 */
class ActivitySeriesController extends Controller
{
    use ManagesActivities;

    public function show(Request $request, Activity $series): Response
    {
        $user = $request->user();
        abort_unless(ActivitySchedule::visibleToStaff($user) || $series->canBeManagedBy($user), 403);

        $series->load(['organizer', 'schedules' => fn ($query) => $query->with('organizer')->withCount('attendances')]);
        $series->schedules->each(fn (ActivitySchedule $activity) => $this->syncStatusBySchedule($activity));

        return Inertia::render('Shared/Activities/Series', [
            'series' => ActivitySeriesResource::one($series),
            // the latest first: a new schedule starts from it
            'activities' => ActivityResource::many($series->schedules),
            'scheduleActivities' => $this->scheduleActivities(),
            'programs' => $this->programOptions(),
            'kiosks' => $this->kioskOptions($series->organizer_id),
        ]);
    }

    /** The page of a new schedule: filled in from the latest one (latest), on ?date=Y-m-d when given. */
    public function createSchedule(Request $request, Activity $series): Response|RedirectResponse
    {
        abort_unless($series->canBeManagedBy($request->user()), 403);
        // an archived activity takes no new schedules
        if ($series->isArchived()) {
            return redirect()->route('activities.series.show', $series);
        }

        $date = (string) $request->query('date', '');
        $latest = $series->schedules()->with('organizer')->first();

        return Inertia::render('Shared/Activities/Create', [
            'series' => ActivitySeriesResource::one($series->load('organizer')),
            'latest' => $latest ? ActivityResource::one($latest) : null,
            'initialDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            'scheduleActivities' => $this->scheduleActivities(),
            'programs' => $this->programOptions(),
            'kiosks' => $this->kioskOptions($series->organizer_id),
        ]);
    }

    /** A new activity: its title. Its schedules are added on its page. */
    public function store(ActivitySeriesRequest $request): RedirectResponse|JsonResponse
    {
        // (tried again when another one got the same activity number at the same moment)
        $series = retry(3, fn () => Activity::create([...$request->validated(), 'organizer_id' => $request->user()->id]), 50,
            fn ($exception) => $exception instanceof UniqueConstraintViolationException);

        return $this->done(
            redirect()->route('activities.series.show', $series),
            'Activity created! Add its first schedule.',
            ['series' => ['id' => $series->getRouteKey()]],
            201,
        );
    }

    /** A new title, also for its schedules. */
    public function update(ActivitySeriesRequest $request, Activity $series): RedirectResponse|JsonResponse
    {
        $series->update($request->validated());

        return $this->done(redirect()->route('activities.series.show', $series), 'Activity title updated.');
    }

    /** No longer used: hidden with its schedules and closed to attendance; its records stay in the reports and history. */
    public function archive(Request $request, Activity $series): RedirectResponse|JsonResponse
    {
        abort_unless($series->canBeManagedBy($request->user()), 403);

        $series->update(['archived_at' => $series->archived_at ?? now()]);

        return $this->done(redirect()->route('activities.index'), 'Activity archived. Its schedules and attendance records are kept.');
    }

    /** In use again, with its schedules. */
    public function restore(Request $request, Activity $series): RedirectResponse|JsonResponse
    {
        abort_unless($series->canBeManagedBy($request->user()), 403);

        $series->update(['archived_at' => null]);

        return $this->done(back(), 'Activity restored.');
    }

    /** Deletes it with its schedules, when none has attendance records. */
    public function destroy(Request $request, Activity $series, ActivityImageService $images): RedirectResponse|JsonResponse
    {
        abort_unless($series->canBeManagedBy($request->user()), 403);

        if (Attendance::forActivity($series->schedules()->select('id'))->exists()) {
            return $this->failed('This activity has attendance records, so it cannot be deleted. Archive it instead.');
        }

        $activities = $series->schedules()->get();
        DB::transaction(fn () => $series->delete());
        $activities->each(fn (ActivitySchedule $activity) => $images->deleteAll($activity));

        return $this->done(redirect()->route('activities.index'), 'Activity deleted successfully!');
    }
}
