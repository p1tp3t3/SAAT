<?php

use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The normalized tables: an attendance refers to its day (activity_day_id) and keeps its Time In and Time Out as rows
 * (attendance_marks); nothing is saved twice (a role's name, a semester's school year, an activity's program scope).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->student = User::where('email', 'participant@campustrack.test')->first();
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->student->setProgram($this->program->id);
});

it('keeps the Time In and Time Out of an attendance as rows of attendance_marks, for its day', function () {
    $activity = makeActivity(['title' => 'Assembly', 'organizer_id' => $this->organizer->id, 'start_date' => now()->subHours(3), 'end_date' => now()->subHour(), 'status' => 'completed']);
    $day = $activity->days()->first();

    $attendance = Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $this->student->id, 'check_in_time' => now()->subHours(3), 'face_photo' => 'in.jpg', 'status' => 'present']);
    expect($attendance->activity_day_id)->toBe($day->id)
        ->and(DB::table('attendance_marks')->where('attendance_id', $attendance->id)->pluck('type')->all())->toBe(['in'])
        ->and(Schema::hasColumns('attendances', ['activity_schedule_id', 'attendance_date', 'session', 'check_in_time', 'face_photo']))->toBeFalse();

    $attendance->update(['check_out_time' => now()->subHour(), 'face_photo_out' => 'out.jpg']);
    $fresh = Attendance::find($attendance->id);
    expect($fresh->check_out_time->timestamp)->toBe(now()->subHour()->timestamp)
        ->and($fresh->face_photo)->toBe('in.jpg')->and($fresh->face_photo_out)->toBe('out.jpg')
        // its activity, date and session are its day's
        ->and($fresh->activity_schedule_id)->toBe($activity->id)->and($fresh->attendance_date->toDateString())->toBe($day->dateString())->and($fresh->session)->toBe(1)
        ->and(Attendance::forActivity($activity)->has('timeIn')->has('timeOut')->count())->toBe(1);

    // a day that goes takes its attendance with it
    $day->delete();
    expect(Attendance::count())->toBe(0)->and(DB::table('attendance_marks')->count())->toBe(0);
});

it('keeps the days and their attendance when the activity is edited', function () {
    $date = fn (int $offset) => now()->addDays($offset)->format('Y-m-d');
    $form = fn (array $days) => ['title' => 'Two Days', ...campusPin(), 'schedule' => array_map(fn (int $offset) => ['date' => $date($offset), 'start_time' => '08:00', 'end_time' => '12:00'], $days)];
    $this->actingAs($this->organizer)->post(route('activities.store'), $form([2, 3]))->assertSessionHasNoErrors();
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Two Days')->firstOrFail();
    $first = $activity->days()->first();
    Attendance::create(['activity_day_id' => $first->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);

    // a later day added, the times changed: the first day is the same row, with its attendance
    $this->actingAs($this->organizer)->put(route('activities.update', $activity), [...$form([2, 3, 4]), 'schedule' => [
        ['date' => $date(2), 'start_time' => '09:00', 'end_time' => '12:00'], ['date' => $date(3), 'start_time' => '08:00', 'end_time' => '12:00'], ['date' => $date(4), 'start_time' => '08:00', 'end_time' => '12:00'],
    ]])->assertSessionHasNoErrors();

    $days = $activity->fresh()->days();
    expect($days)->toHaveCount(3)
        ->and($days->first()->id)->toBe($first->id)->and($days->first()->starts_at->format('H:i'))->toBe('09:00')
        ->and($days->first()->qr_code)->toBe($first->qr_code)
        ->and(Attendance::forActivity($activity)->count())->toBe(1);
});

it('saves who a day is for as its programs and own_audience, and an activity\'s as its programs', function () {
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $date = now()->addDays(2)->format('Y-m-d');
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Split Day', ...campusPin(), 'separate_audiences' => true, 'program_scope' => 'specific', 'program_ids' => [$this->program->id],
        'schedule' => [
            ['date' => $date, 'session' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'program_scope' => 'specific', 'program_ids' => [$bshm->id]],
            ['date' => $date, 'session' => 2, 'start_time' => '13:00', 'end_time' => '15:00', 'program_scope' => 'all', 'year_levels' => [1]],
        ],
    ])->assertSessionHasNoErrors();

    $activity = ActivitySchedule::whereRelation('series', 'title', 'Split Day')->firstOrFail();
    [$morning, $afternoon] = $activity->days()->values()->all();
    expect([$morning->own_audience, $morning->program_scope, $morning->programs->pluck('id')->all()])->toBe([true, 'specific', [$bshm->id]])
        // every program: its own students, without programs
        ->and([$afternoon->own_audience, $afternoon->program_scope, $afternoon->programs->all()])->toBe([true, 'all', []])
        ->and(Schema::hasColumn('activity_days', 'program_scope') || Schema::hasColumn('activity_schedules', 'program_scope'))->toBeFalse();

    // an activity of every program has none
    $open = makeActivity(['title' => 'Open', 'organizer_id' => $this->organizer->id, 'program_scope' => 'all', 'start_date' => now()->addDay()]);
    $limited = makeActivity(['title' => 'Limited', 'organizer_id' => $this->organizer->id, 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'start_date' => now()->addDay()]);
    expect($open->program_scope)->toBe('all')->and($limited->program_scope)->toBe('specific')
        ->and(ActivitySchedule::forPrograms([$bshm->id])->whereKey([$open->id, $limited->id])->pluck('id')->all())->toBe([$open->id]);
});

it('keeps the school year of a report filter only for a whole school year, and shows roles by their name', function () {
    $semester = Semester::current() ?? Semester::firstOrFail();
    $id = $this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['type' => 'students', 'period' => 'term', 'school_year' => $semester->school_year_id, 'semester' => $semester->id])
        ->assertCreated()->assertJsonPath('filter.values.school_year', $semester->school_year_id)->json('filter.id');
    expect(ReportFilter::find($id)->school_year_id)->toBeNull()->and(ReportFilter::find($id)->period()[2])->toBe($semester->label());

    $year = $this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['type' => 'students', 'period' => 'term', 'school_year' => $semester->school_year_id])->json('filter.id');
    expect(ReportFilter::find($year)->school_year_id)->toBe($semester->school_year_id)
        ->and(Schema::hasColumn('roles', 'display_name'))->toBeFalse();
});
