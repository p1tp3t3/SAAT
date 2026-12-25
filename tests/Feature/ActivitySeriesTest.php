<?php

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The reusable activities (ACT-2026-1208-01), each with its schedules (2026-12-15-01): the times it is held, with their days.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    $this->travelTo('2026-12-08 09:00');

    $this->organizer = User::where('email', 'organizer@campustrack.test')->firstOrFail();
    $this->admin = User::where('email', 'admin@campustrack.test')->firstOrFail();
    $this->student = User::where('email', 'participant@campustrack.test')->firstOrFail();

    $this->days = fn (string ...$dates) => ['schedule' => array_map(fn ($date) => ['date' => $date, 'start_time' => '09:00', 'end_time' => '11:00'], $dates), ...campusPin()];
    $this->add = fn (Activity $series, array $data, ?User $user = null) => $this->actingAs($user ?? $this->organizer)
        ->postJson(route('activities.store'), ['series' => $series->getRouteKey(), ...$data]);

    $this->actingAs($this->organizer)->postJson(route('activities.store'), [
        'title' => 'Clean-Up Drive', ...($this->days)('2026-12-15', '2026-12-16'), 'venue_photo' => UploadedFile::fake()->image('venue.jpg'),
    ])->assertCreated();
    $this->series = Activity::where('title', 'Clean-Up Drive')->firstOrFail();
});

it('holds an activity again: each schedule is numbered by its first date and its order in the activity', function () {
    ($this->add)($this->series, ['title' => 'Another title', 'schedule_title' => 'Batch 2', ...($this->days)('2027-01-20', '2027-01-21')])->assertCreated()
        ->assertJsonPath('message', 'Batch 2 (2027-01-20-02) added!');
    // its own title cannot be empty
    ($this->add)($this->series, ['schedule_title' => '', ...($this->days)('2027-02-10')])->assertStatus(422)->assertJsonValidationErrors('schedule_title');
    // an administrator (a system administrator) cannot: no activities for them
    ($this->add)($this->series, ($this->days)('2027-02-10'), $this->admin)->assertForbidden();
    ($this->add)($this->series, ($this->days)('2027-02-10'))->assertCreated();

    $schedules = $this->series->schedules()->get();
    expect($schedules->pluck('schedule_no')->all())->toBe(['2027-02-10-03', '2027-01-20-02', '2026-12-15-01'])
        ->and($schedules->pluck('activity_number')->unique()->all())->toBe([$this->series->activity_number])
        ->and($schedules->pluck('schedule_title')->all())->toBe(['Schedule 3', 'Batch 2', 'Schedule 1'])
        ->and($schedules->pluck('title')->unique()->all())->toBe(['Clean-Up Drive'])
        ->and($schedules->pluck('organizer_id')->unique()->all())->toBe([$this->organizer->id])
        ->and($schedules->map->dayCount()->all())->toBe([1, 2, 2]);

    // each has its own copy of the venue photo
    $photos = $schedules->map(fn (ActivitySchedule $activity) => $activity->imagePath($activity->placeDay()->venue_photo));
    expect($photos->unique())->toHaveCount(3);
    Storage::disk('local')->assertExists($photos->all());

    // the list has the activity once, its page all the schedules
    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('series', function ($rows) {
            $row = collect($rows)->where('title', 'Clean-Up Drive')->sole();

            return $row['schedules_count'] === 3 && $row['schedule']['schedule_no'] === '2026-12-15-01';
        }));
    $this->actingAs($this->organizer)->get(route('activities.series.show', $this->series))
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Activities/Series')->has('activities', 3)->where('activities.0.schedule_no', '2027-02-10-03'));
});

it('changes a schedule number with its first date, and the title for every schedule', function () {
    ($this->add)($this->series, ($this->days)('2027-01-20'))->assertCreated();
    $second = $this->series->schedules()->first();

    $this->actingAs($this->organizer)->putJson(route('activities.update', $second), ['title' => 'Coastal Clean-Up', 'status' => 'pending', ...($this->days)('2027-01-25')])->assertOk();

    expect($second->fresh()->schedule_no)->toBe('2027-01-25-02')
        ->and($this->series->fresh()->title)->toBe('Coastal Clean-Up')
        ->and(ActivitySchedule::where('activity_id', $this->series->id)->get()->pluck('title')->unique()->all())->toBe(['Coastal Clean-Up']);
    $folder = "activities/{$this->series->activity_number}-Coastal Clean-Up";
    expect(Storage::disk('local')->directories($folder))->toBe([$folder.'/2026-12-15-01', $folder.'/2027-01-25-02']);
});

it('lets only its organizer and the administrators add schedules, archive or delete it', function () {
    $other = User::factory()->organizer()->create();
    foreach ([$other, $this->student] as $user) {
        ($this->add)($this->series, ($this->days)('2027-01-20'), $user)->assertForbidden();
        $this->actingAs($user)->postJson(route('activities.series.archive', $this->series))->assertForbidden();
        $this->actingAs($user)->deleteJson(route('activities.series.destroy', $this->series))->assertForbidden();
    }
    expect($this->series->schedules()->count())->toBe(1)->and($this->series->fresh()->isArchived())->toBeFalse();
});

it('opens a new schedule on its own page, filled in from the latest one, for its organizer only', function () {
    $this->actingAs($this->organizer)->get(route('activities.series.schedules.create', [$this->series, 'date' => '2027-03-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Activities/Create', false)
            ->where('series.id', $this->series->getRouteKey())
            ->where('latest.id', $this->series->schedules()->first()->getRouteKey())
            ->where('initialDate', '2027-03-01'));
    // a date that is not one: none
    $this->actingAs($this->organizer)->get(route('activities.series.schedules.create', [$this->series, 'date' => 'soon']))
        ->assertInertia(fn (Assert $page) => $page->where('initialDate', null));

    $this->actingAs(User::factory()->organizer()->create())->get(route('activities.series.schedules.create', $this->series))->assertForbidden();
    // archived: back to its page
    $this->actingAs($this->organizer)->postJson(route('activities.series.archive', $this->series))->assertOk();
    $this->actingAs($this->organizer)->get(route('activities.series.schedules.create', $this->series))->assertRedirect(route('activities.series.show', $this->series));
});

it('hides every schedule of an archived activity, and adds none until it is restored', function () {
    ($this->add)($this->series, ($this->days)('2027-01-20'))->assertCreated();
    $ids = $this->series->schedules()->get()->map->getRouteKey();
    $listed = fn () => $this->actingAs($this->student)->get(route('student.activities.index'))->viewData('page')['props']['activities'];

    expect(collect($listed())->pluck('id')->intersect($ids))->toHaveCount(2);
    $this->actingAs($this->organizer)->postJson(route('activities.series.archive', $this->series))->assertOk();
    expect(collect($listed())->pluck('id')->intersect($ids))->toHaveCount(0);
    ($this->add)($this->series, ($this->days)('2027-02-10'))->assertStatus(422);

    $this->actingAs($this->organizer)->postJson(route('activities.series.restore', $this->series))->assertOk();
    expect(collect($listed())->pluck('id')->intersect($ids))->toHaveCount(2);
    ($this->add)($this->series, ($this->days)('2027-02-10'))->assertCreated();
});

it('deletes one schedule and keeps the others with their attendance', function () {
    ($this->add)($this->series, ($this->days)('2027-01-20'))->assertCreated();
    [$second, $first] = $this->series->schedules()->get()->all();
    Attendance::create(['activity_schedule_id' => $first->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);

    $this->actingAs($this->organizer)->deleteJson(route('activities.destroy', $second))->assertOk()->assertJsonPath('message', 'Schedule 2027-01-20-02 deleted.');
    $this->actingAs($this->organizer)->deleteJson(route('activities.destroy', $first))->assertStatus(422);
    expect($this->series->schedules()->pluck('id')->all())->toBe([$first->id]);
    Storage::disk('local')->assertExists($first->imagePath($first->placeDay()->venue_photo));
});

it('creates an activity with only its title, then its schedules, and renames it for all of them', function () {
    $this->actingAs($this->organizer)->postJson(route('activities.series.store'), ['title' => ''])->assertStatus(422)->assertJsonValidationErrors('title');
    $this->actingAs($this->student)->postJson(route('activities.series.store'), ['title' => 'Nope'])->assertForbidden();
    $this->actingAs($this->organizer)->postJson(route('activities.series.store'), ['title' => 'Blood Drive'])->assertCreated();
    $series = Activity::where('title', 'Blood Drive')->firstOrFail();
    expect($series->activity_number)->toBe('ACT-2026-1208-02')->and($series->organizer_id)->toBe($this->organizer->id)->and($series->schedules()->count())->toBe(0);

    // listed and opened without schedules
    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('series.0.title', 'Blood Drive')->where('series.0.schedule', null));
    $this->actingAs($this->organizer)->get(route('activities.series.show', $series))->assertInertia(fn (Assert $page) => $page->has('activities', 0));

    ($this->add)($series, ['schedule_title' => 'Batch 1', ...($this->days)('2027-01-20')])->assertCreated();
    $schedule = $series->schedules()->firstOrFail();
    expect($schedule->title)->toBe('Blood Drive')->and($schedule->schedule_no)->toBe('2027-01-20-01');

    // a schedule is edited without the activity's title; the title is changed for all of them
    $this->actingAs($this->organizer)->putJson(route('activities.update', $schedule), ['schedule_title' => 'First Batch', 'status' => 'pending', ...($this->days)('2027-01-20')])->assertOk();
    $this->actingAs(User::factory()->organizer()->create())->putJson(route('activities.series.update', $series), ['title' => 'Nope'])->assertForbidden();
    $this->actingAs($this->organizer)->putJson(route('activities.series.update', $series), ['title' => 'Blood Donation'])->assertOk();
    expect($schedule->fresh()->only(['title', 'schedule_title']))->toBe(['title' => 'Blood Donation', 'schedule_title' => 'First Batch']);
});

it('counts an activity once however often it is held, and nobody absent on the days after it was archived', function () {
    ($this->add)($this->series, ($this->days)('2027-01-20'))->assertCreated();
    [$second, $first] = $this->series->schedules()->get()->all();
    $day = $first->days()->first();
    Attendance::create([
        'activity_schedule_id' => $first->id, 'user_id' => $this->student->id, 'attendance_date' => $day->dateString(), 'check_in_time' => $day->starts_at, 'status' => 'present',
    ]);

    // the first schedule is over (2 days, 1 attended), then the activity is archived before the second one's date
    $this->travelTo($first->end_date->copy()->addDay());
    $this->series->update(['archived_at' => now()]);
    $this->travelTo($second->end_date->copy()->addDay());

    $this->actingAs($this->organizer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.total_activities', 1)->where('stats.schedules', 2)
        ->where('analyticsSummary.total_students', 2)->where('analyticsSummary.total_attendance', 1)
        ->where('stats.attendance_rate', fn ($rate) => (float) $rate === 50.0));
    $this->actingAs($this->organizer)->get(route('organizer.analytics'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.activities', 1)->where('summary.schedules', 1)->where('summary.absent', 1)->has('trend', 1));
    // the student sees the same rate, and nothing to come
    $this->actingAs($this->student)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('stats.rate', 50)->where('stats.missed', 1)->where('stats.upcoming', 0));
});

it('shows an activity\'s analytics across its schedules to its organizer only', function () {
    ($this->add)($this->series, ['schedule_title' => 'Batch 2', ...($this->days)('2027-01-20')])->assertCreated();
    $first = $this->series->schedules()->get()->last();
    $day = $first->days()->first();
    Attendance::create([
        'activity_schedule_id' => $first->id, 'user_id' => $this->student->id, 'attendance_date' => $day->dateString(), 'check_in_time' => $day->starts_at, 'status' => 'late',
    ]);
    // the first schedule is over (2 days, 1 attended); the second one is still to come
    $this->travelTo($first->end_date->copy()->addDay());

    $this->actingAs($this->organizer)->get(route('activities.series.analytics', $this->series))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Series')
            ->where('summary.schedules', 2)->where('summary.held', 1)
            ->where('summary.expected', 2)->where('summary.attended', 1)->where('summary.absent', 1)
            ->where('summary.attendance_rate', fn ($rate) => (float) $rate === 50.0)
            ->where('schedules.0.title', 'Schedule 1')->where('schedules.0.held', true)
            ->where('schedules.1.title', 'Batch 2')->where('schedules.1.held', false)->where('schedules.1.attendance_rate', null)
            ->has('programs', 1)
            // each year level's: together, the same 2 expected and 1 attended
            ->where('yearLevels', fn ($rows) => collect($rows)->sum('expected') === 2 && collect($rows)->sum('attended') === 1));

    // and as a PDF report
    $pdf = queuedReport($this->organizer, route('activities.series.analytics.generate', $this->series));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();

    // not for administrators, nor for other staff
    $this->actingAs($this->admin)->get(route('activities.series.analytics', $this->series))->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('activities.series.analytics.generate', $this->series))->assertForbidden();
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $this->actingAs($head)->get(route('activities.series.analytics', $this->series))->assertForbidden();
});
