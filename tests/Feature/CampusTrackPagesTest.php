<?php

use App\Events\AttendanceEvent;
use App\Events\NotificationEvent;
use App\Events\ReportProgressEvent;
use App\Http\Controllers\Modules\Shared\Report\ReportGeneratorController;
use App\Jobs\GenerateReportJob;
use App\Jobs\ProcessQRAttendanceJob;
use App\Jobs\UpdateStudentEnrollmentJob;
use App\Models\Activity;
use App\Models\ActivityLog as LogEntry;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Kiosk;
use App\Models\Notification;
use App\Models\Program;
use App\Models\ReportFilter;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\EnrollmentService;
use App\Services\StudentBulkUpdateService;
use App\Services\SystemReportService;
use App\Support\ActivityFiles;
use App\Support\ActivityLog;
use App\Support\KioskLink;
use App\Support\Notifications;
use App\Support\PdfPhoto;
use App\Support\ReportExports;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::where('email', 'admin@campustrack.test')->first();
    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->student = User::where('email', 'participant@campustrack.test')->first();

    // seeded with the other default programs (ProgramSeeder)
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->student->setProgram($this->program->id);

    $this->activity = makeActivity([
        'title' => 'Orientation',
        'organizer_id' => $this->organizer->id,
        'start_date' => now()->subMinutes(10),
        'end_date' => now()->addHour(),
        'status' => 'active',
        'qr_code' => 'abc123',
        'program_scope' => 'specific',
        'program_ids' => [$this->program->id],
    ]);
});

it('shows the analytics of an activity with its title, each day and the check-in times', function () {
    $checkIn = $this->activity->start_date->copy()->addMinutes(5);
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => $checkIn, 'status' => 'present']);

    $this->actingAs($this->organizer)->get(route('activities.analytics', $this->activity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Activity', false)
            ->where('activity.title', 'Orientation')
            ->where('activity.status', 'active')
            ->where('activity.days', 1)
            ->has('days', 1)
            ->where('days.0.attended', 1)
            // each year level's: together, the one check-in
            ->where('yearLevelBreakdown', fn ($rows) => collect($rows)->sum('attended') === 1)
            ->has('checkInTimes', 1)
            ->where('checkInTimes.0.count', 1)
            ->missing('analyses'));
});

it('gives activity organizers an analytics overview of their own activities', function () {
    $workshop = makeActivity([
        'title' => 'Workshop', 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => 'workshop',
        'start_date' => now()->subDays(3), 'end_date' => now()->subDays(3)->addHours(2),
    ]);
    Attendance::create(['activity_schedule_id' => $workshop->id, 'user_id' => $this->student->id, 'check_in_time' => $workshop->start_date, 'status' => 'present']);
    // someone else's activity is not part of it
    makeActivity([
        'title' => 'Other Organizer Event', 'organizer_id' => $this->admin->id, 'status' => 'completed', 'qr_code' => 'other',
        'start_date' => now()->subDays(5), 'end_date' => now()->subDays(5)->addHour(),
    ]);

    $this->actingAs($this->organizer)->get(route('organizer.analytics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ActivityOrganizer/Analytics', false)
            ->where('activityCount', 2)
            ->has('trend', 1)
            ->where('trend.0.title', 'Workshop')
            ->has('byYearLevel', 4)
            ->where('needsAttention', fn ($students) => collect($students)->contains('id', $this->student->id))
            ->where('analyses', fn ($analyses) => collect($analyses)->contains('user_id', $this->student->id)));

    // narrowed to one program
    $this->actingAs($this->organizer)->get(route('organizer.analytics', ['program' => $this->program->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedProgram', $this->program->id)
            ->where('byProgram', fn ($programs) => collect($programs)->pluck('label')->all() === ['BSIT']));

    // their students: attendance at their activities (the workshop: attended) and their rolling average
    $this->actingAs($this->organizer)->get(route('organizer.students.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ActivityOrganizer/Students', false)
            ->where('activityCount', 2)
            ->where('students', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $this->student->id
                && $row['eligible'] === 1 && $row['attended'] === 1 && ! array_key_exists('late', $row) && array_key_exists('rolling_attendance', $row['analysis']) && ! array_key_exists('risk', $row['analysis']))));

    // administrators and students do not have them
    foreach (['organizer.analytics', 'organizer.students.index'] as $name) {
        $this->actingAs($this->admin)->get(route($name))->assertForbidden();
        $this->actingAs($this->student)->get(route($name))->assertForbidden();
    }
});

it('renders every administrator page', function () {
    $pages = [
        route('dashboard') => 'Admin/Dashboard',
        route('admin.activity-logs.index') => 'Admin/ActivityLogs/Index',
        route('programs.index') => 'Admin/Programs/Index',
        route('programs.create') => 'Admin/Programs/Form',
        route('admin.users.index') => 'Admin/Users/Index',
        route('admin.users.create') => 'Admin/Users/Form',
        route('admin.users.edit', $this->student) => 'Admin/Users/Form',
        route('admin.settings.index') => 'Admin/Settings/Index',
        route('admin.school-years.index') => 'Admin/SchoolYears/Index',
        route('notifications.index') => 'Shared/Notifications/Index',
    ];

    // a student's page is their profile
    $this->actingAs($this->admin)->get(route('admin.users.show', $this->student))->assertRedirect(route('students.profile', $this->student));

    foreach ($pages as $url => $component) {
        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }

    // no activities: they are the activity organizers' and program heads' (administrators are system administrators)
    foreach ([route('activities.index'), route('activities.series.show', $this->activity->series), route('activities.show', $this->activity), route('activities.edit', $this->activity)] as $url) {
        $this->actingAs($this->admin)->get($url)->assertForbidden();
    }

    // students, analytics and the attendance / activity reports are the activity organizers'
    foreach ([route('organizer.students.index'), route('organizer.reports.summary'), route('organizer.reports.attendance'), route('organizer.reports.activities'), route('organizer.analytics'), route('activities.analytics', $this->activity)] as $url) {
        $this->actingAs($this->admin)->get($url)->assertForbidden();
    }
});

it('renders every activity organizer page', function () {
    $pages = [
        route('activities.index') => 'Shared/Activities/Index',
        route('activities.series.show', $this->activity->series) => 'Shared/Activities/Series',
        route('activities.show', $this->activity) => 'Shared/Activities/Show',
        route('activities.edit', $this->activity) => 'Shared/Activities/Edit',
        route('activities.analytics', $this->activity) => 'Shared/Analytics/Activity',
        route('organizer.reports.summary') => 'Shared/Reports/Summary',
        route('organizer.reports.attendance') => 'Shared/Reports/Attendance',
        route('organizer.reports.activities') => 'Shared/Reports/Activities',
    ];

    foreach ($pages as $url => $component) {
        $this->actingAs($this->organizer)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }
});

it('scopes activity organizers to their own activities and blocks admin-only pages', function () {
    $this->actingAs($this->organizer)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('ActivityOrganizer/Dashboard', false)->where('stats.total_activities', 1));

    $this->actingAs($this->organizer)->get(route('activities.show', $this->activity))->assertOk();

    // student analytics are the activity organizer's (the student can attend their Orientation), not the admin's
    $this->actingAs($this->organizer)->get(route('organizer.students.analytics', $this->student))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Student', false)->has('student.name'));
    $this->actingAs($this->admin)->get(route('organizer.students.analytics', $this->student))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('admin.users.index'))->assertForbidden();
    // programs: activity organizers only view them (see AdminScopeTest)
    $this->actingAs($this->organizer)->get(route('programs.create'))->assertForbidden();
});

it('opens the kiosk without signing in by its signed link only, which its organizer gets from Kiosk Management', function () {
    // adding a kiosk gives its signed link; students cannot get it
    $link = $this->actingAs($this->organizer)->postJson(route('kiosks.store'))->assertCreated()->json('kiosk.url');
    $kiosk = Kiosk::sole();
    expect($link)->toContain('/kiosk/')->toContain('signature=')->not->toContain('expires=');
    $this->actingAs($this->student)->getJson(route('activities.kiosks', $this->activity))->assertForbidden();
    auth()->logout();

    // (on the device that started it)
    $this->withCredentials()->withCookie($kiosk->cookieName(), $kiosk->start());
    // no sign-in needed with the link; its feed and photos are signed too
    $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/Kiosk', false)
        ->where('activities.0.title', 'Orientation')
        ->has('activities.0.schedule.0.qr_code')
        ->where('activities.0.submit_url', fn ($url) => str_contains($url, 'signature='))
        ->where('feedUrl', fn ($url) => str_contains($url, 'signature='))
        ->where('channel', KioskLink::channel($this->organizer->id)));
    $feed = KioskLink::feedUrl($kiosk);
    $this->getJson($feed)->assertOk()->assertJsonStructure(['attendances']);

    // its address carries the encrypted id, not the number, and the number does not open it
    expect($link)->not->toContain("terminals/{$kiosk->id}?")->toContain('terminals/'.$kiosk->getRouteKey().'?')
        ->and(KioskLink::submitUrl($kiosk, $this->activity))->not->toContain("kiosk={$kiosk->id}&");
    $this->get(URL::signedRoute('kiosk.show', ['kiosk' => (string) $kiosk->id]))->assertNotFound();

    // without the signature, or with a made-up one: nothing
    $this->get(route('kiosk.show', $kiosk))->assertForbidden();
    $this->get(preg_replace('/signature=[^&]+/', 'signature=madeup', $link))->assertForbidden();
    $this->getJson(route('kiosk.feed', $kiosk))->assertForbidden();

    // the link has no expiry time: the activity is over, and the kiosk goes on with the organizer's next one
    $this->travelTo($this->activity->days()->last()->ends_at->copy()->addDays(3));
    $this->getJson($feed)->assertOk()->assertJsonPath('attendances', []);
    $this->get($link)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/Kiosk', false)->where('activities', []));
    $this->activity->activityDays()->first()->update(['date' => today(), 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'status' => 'pending']);
    $this->get($link)->assertInertia(fn (Assert $page) => $page->has('activities', 1));
});

it('shows the other activities in the form of a schedule, with who they are for', function () {
    $this->actingAs($this->organizer)->get(route('activities.series.show', $this->activity->series))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Activities/Series', false)
        ->has('scheduleActivities.0', fn (Assert $entry) => $entry->hasAll(['title', 'start', 'end', 'program_scope', 'programs', 'year_levels'])->etc()));
});

it('gives a day to whoever schedules it first, per program and year level (activity organizer and program head)', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $date = now()->addDays(10)->toDateString();
    $label = now()->addDays(10)->format('M d');
    $on = fn (string $day, string $from = '08:00', string $to = '12:00') => ['schedule' => [['date' => $day, 'start_time' => $from, 'end_time' => $to]], ...campusPin()];
    $forBshm = fn (array $levels = []) => ['program_scope' => 'specific', 'program_ids' => [$bshm->id], 'year_levels' => $levels];

    // the activity organizer has the 1st and 2nd Year of every program that day
    $this->actingAs($this->organizer)->post(route('activities.store'), ['title' => 'Foundation Week', 'year_levels' => [1, 2], ...$on($date)])->assertSessionHasNoErrors();

    // the program head: not for every year level, but for the 3rd and 4th Year it is open
    $this->actingAs($head)->post(route('activities.store'), ['title' => 'HM Day', ...$forBshm(), ...$on($date, '13:00', '15:00')])
        ->assertSessionHasErrors(['schedule' => "{$label} is already taken by “Foundation Week” for 1st Year, 2nd Year of BSHM. Still open that day: 3rd Year, 4th Year."]);
    $this->actingAs($head)->post(route('activities.store'), ['title' => 'HM Day', ...$forBshm([3, 4]), ...$on($date, '13:00', '15:00')])->assertSessionHasNoErrors();

    // and the other way round: the program head holds every year level of BSHM on another day,
    // so an activity for every program cannot use it (one for the other programs can)
    $other = now()->addDays(11)->toDateString();
    $this->actingAs($head)->post(route('activities.store'), ['title' => 'HM Fair', ...$forBshm(), ...$on($other)])->assertSessionHasNoErrors();
    $this->actingAs($this->organizer)->post(route('activities.store'), ['title' => 'Assembly', ...$on($other)])
        ->assertSessionHasErrors(['schedule' => now()->addDays(11)->format('M d').' is already taken by “HM Fair” for every year level of BSHM. Every year level of BSHM is taken that day: leave it out or choose another date.']);
    $this->actingAs($this->organizer)->post(route('activities.store'), ['title' => 'IT Talk', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], ...$on($other)])->assertSessionHasNoErrors();

    // editing keeps its own day; a cancelled day frees it
    $fair = ActivitySchedule::whereRelation('series', 'title', 'HM Fair')->firstOrFail();
    $this->actingAs($head)->put(route('activities.update', $fair), ['title' => 'HM Fair (renamed)', ...$forBshm(), ...$on($other, '09:00', '12:00')])->assertSessionHasNoErrors();
    $fair->activityDays()->update(['status' => 'cancelled']);
    $this->actingAs($this->organizer)->post(route('activities.store'), ['title' => 'Assembly', ...$on($other)])
        ->assertSessionHasErrors(); // IT Talk still holds BSIT that day
    $this->actingAs($this->organizer)->post(route('activities.store'), ['title' => 'HM Assembly', ...$forBshm(), ...$on($other)])->assertSessionHasNoErrors();
});

it('marks a Time In from the start as late, and closes it 15 minutes after the start: absent', function () {
    $this->travelTo(now()->startOfDay()->addHours(7));
    $start = now()->addHour(); // 8:00
    $activity = makeActivity([
        'title' => 'Morning Assembly', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'assembly',
        'start_date' => $start, 'end_date' => $start->copy()->addHours(2),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $late = User::factory()->student()->inProgram($this->program)->create();
    $scan = fn (User $user) => $this->actingAs($user)->postJson(route('activities.attendance.scan', $activity), [
        'source' => 'qr', 'qr_code' => 'assembly', 'face_photo' => UploadedFile::fake()->image('me.jpg'), 'agreed' => '1', ...atCampus(),
    ]);

    $absent = User::factory()->student()->inProgram($this->program)->create();
    $status = fn ($at) => Attendance::timeInStatus($activity->days()->first(), $at);
    expect($status($start->copy()->subSecond()))->toBe('present')
        ->and($status($start->copy()))->toBe('late')
        ->and($status($start->copy()->addMinutes(15)))->toBe('late')
        ->and($status($start->copy()->addMinutes(15)->addSecond()))->toBe('absent');

    // before the start: on time; up to 15 minutes after it: late; then Time In is closed
    $this->travelTo($start->copy()->subMinute());
    $scan($this->student)->assertOk();
    $this->travelTo($start->copy()->addMinutes(15));
    $scan($late)->assertOk();
    $this->travelTo($start->copy()->addMinutes(16));
    $scan($absent)->assertStatus(422)->assertJsonPath('action_message', 'Time In closed at 8:15 AM, 15 minutes after the start. You are considered absent.');
    expect(Attendance::forActivity($activity->id)->where('user_id', $absent->id)->exists())->toBeFalse();
    // who already timed in is told so, not that they are absent
    $scan($late)->assertStatus(409);

    expect(Attendance::forActivity($activity->id)->where('user_id', $this->student->id)->value('status'))->toBe('present')
        ->and(Attendance::forActivity($activity->id)->where('user_id', $late->id)->value('status'))->toBe('late');

    // Time Out keeps the late status; both count as attended
    $this->travelTo($start->copy()->addHours(2)->addMinutes(5));
    $scan($late)->assertOk();
    $scan($absent)->assertStatus(422);
    expect(Attendance::forActivity($activity->id)->where('user_id', $late->id)->value('status'))->toBe('late');
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance'))
        ->assertInertia(fn (Assert $page) => $page->where('summary.late', 1)->where('summary.present', fn ($present) => $present >= 2));
});

it('broadcasts each Time In on the activity private channel, for its live log and kiosk (Reverb)', function () {
    Event::fake([AttendanceEvent::class]);

    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $this->activity), [
        'source' => 'qr', 'qr_code' => 'abc123', 'face_photo' => UploadedFile::fake()->image('me.jpg'), 'agreed' => '1', ...atCampus(),
    ])->assertOk();

    Event::assertDispatched(AttendanceEvent::class, function ($event) {
        $channel = $event->broadcastOn()[0];

        return $event->mode === 'time-in'
            && $channel instanceof PrivateChannel
            && $channel->name === 'private-activities.'.$this->activity->getRouteKey()
            // and the kiosk's public channel (a secret name)
            && $event->broadcastOn()[1]->name === KioskLink::channel($this->organizer->id)
            && $event->broadcastAs() === 'attendance.recorded'
            && array_keys($event->broadcastWith()) === ['attendance_id', 'date', 'mode'];
    });
});

it('sends no notification for a Time In (with many students at once it would be one for every staff member per scan)', function () {
    Event::fake([NotificationEvent::class]);

    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $this->activity), [
        'source' => 'qr', 'qr_code' => 'abc123', 'face_photo' => UploadedFile::fake()->image('me.jpg'), 'agreed' => '1', ...atCampus(),
    ])->assertOk();

    Event::assertNotDispatched(NotificationEvent::class);
    expect(Notification::count())->toBe(0);
});

it('lets activity organizers see every activity but change only their own', function () {
    $other = makeActivity([
        'title' => 'Admin Assembly', 'organizer_id' => $this->admin->id, 'status' => 'pending', 'qr_code' => 'assembly',
        'start_date' => now()->addDays(3), 'end_date' => now()->addDays(3)->addHours(2),
    ]);

    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 2)
            ->where('activities', fn ($list) => collect($list)->firstWhere('title', 'Admin Assembly')['can_manage'] === false
                && collect($list)->firstWhere('id', $this->activity->getRouteKey())['can_manage'] === true));
    $this->actingAs($this->organizer)->get(route('activities.show', $other))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('activity.can_manage', false));
    $this->actingAs($this->organizer)->get(route('activities.edit', $other))->assertForbidden();
    $this->actingAs($this->organizer)->post(route('activities.cancel', $other))->assertForbidden();
    $this->actingAs($this->organizer)->delete(route('activities.destroy', $other))->assertForbidden();
    expect($other->fresh())->not->toBeNull();

});

it('renders the student pages', function () {
    foreach ([
        route('dashboard') => 'Student/Dashboard',
        route('student.scanner') => 'Student/Scanner',
        route('student.history') => 'Student/History',
        route('student.activities.index') => 'Student/Activities',
        route('notifications.index') => 'Shared/Notifications/Index',
        route('student.activities.show', $this->activity) => 'Student/Activity',
        route('profile.show') => 'Profile/Show',
    ] as $url => $component) {
        $this->actingAs($this->student)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component, false));
    }

    $this->actingAs($this->student)->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('notifications.index'))->assertOk(); // still signed in as the student
    auth()->logout();
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
});

it('serves every role its dashboard at /dashboard and redirects the old addresses there', function () {
    expect(route('dashboard', absolute: false))->toBe('/dashboard');

    $this->actingAs($this->organizer)->get('/admin')->assertRedirect('/dashboard');
    $this->actingAs($this->student)->get('/student')->assertRedirect('/dashboard');
    $this->actingAs($this->student)->get('/admin')->assertForbidden();
});

it('records a time in with a face photo and adds the user to the roster', function () {
    Storage::fake('local');
    $url = route('activities.attendance.scan', $this->activity);

    $scan = ['source' => 'qr', 'qr_code' => 'abc123', ...atCampus()];

    // students check in only by scanning the activity's QR code
    $this->actingAs($this->student)->postJson($url, ['preflight' => 1])
        ->assertStatus(422)->assertJson(['message' => "Scan the activity's QR code to check in."]);
    $this->actingAs($this->student)->postJson($url, ['source' => 'manual', 'preflight' => 1])->assertStatus(422);
    $this->actingAs($this->student)->postJson($url, ['source' => 'qr', 'qr_code' => 'wrong', 'preflight' => 1])
        ->assertStatus(422)->assertJson(['message' => 'This QR code is no longer valid. Scan the QR code shown at the venue now.']);

    $this->actingAs($this->student)->postJson($url, [...$scan, 'preflight' => 1])
        ->assertOk()->assertJson(['preflight' => true, 'mode' => 'time-in']);

    $this->actingAs($this->student)->postJson($url, $scan)->assertStatus(422);

    // the photo without the confirmation that they are at the activity: refused
    $this->actingAs($this->student)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJson(['message' => 'Confirm that you are at the activity before submitting your attendance.']);
    expect(Attendance::where('user_id', $this->student->id)->exists())->toBeFalse();

    $this->actingAs($this->student)->post($url, [
        ...$scan,
        'face_photo' => UploadedFile::fake()->image('face.jpg'), 'agreed' => '1',
    ], ['Accept' => 'application/json'])->assertOk()->assertJson(['success' => true, 'status' => 'late']);

    expect(Attendance::where('user_id', $this->student->id)->count())->toBe(1)
        ->and(Attendance::where('user_id', $this->student->id)->first()->agreed_at)->not->toBeNull();

    $this->actingAs($this->student)->postJson($url, [...$scan, 'preflight' => 1])->assertStatus(409);
});

it('takes attendance only within the activity day, never in advance or after it', function () {
    $activity = makeActivity([
        'title' => 'Seminar',
        'organizer_id' => $this->organizer->id,
        'start_date' => '2026-12-10 09:00:00',
        'end_date' => '2026-12-10 11:00:00',
        'qr_code' => 'seminar-qr',
        'program_scope' => 'all',
    ]);
    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => 'seminar-qr', 'preflight' => 1, ...atCampus()];

    // days before, and more than 30 minutes before it starts: not yet
    foreach (['2026-12-08 09:00:00', '2026-12-10 08:00:00'] as $at) {
        $this->travelTo(Carbon\Carbon::parse($at));
        $this->actingAs($this->student)->postJson($url, $scan)
            ->assertStatus(422)->assertJsonPath('action_message', 'Time In is not yet available. Attendance opens at '.(str_starts_with($at, '2026-12-10') ? '8:30 AM.' : 'Dec 10, 8:30 AM.'));
    }

    // from 30 minutes before the start, and during the day (Time Out after it ends, the same day)
    $this->travelTo(Carbon\Carbon::parse('2026-12-10 08:35:00'));
    $this->actingAs($this->student)->postJson($url, $scan)->assertOk()->assertJson(['mode' => 'time-in']);
    // nobody gets a notification for it
    expect(Notification::count())->toBe(0);

    // the day after: neither Time In nor Time Out
    $this->travelTo(Carbon\Carbon::parse('2026-12-11 08:00:00'));
    $this->actingAs($this->student)->postJson($url, $scan)
        ->assertStatus(422)->assertJsonPath('action_message', 'Attendance for this activity was only open on Dec 10, 2026.');

    // an activity just after midnight does not open the evening before
    $early = makeActivity([
        'title' => 'Dawn Run',
        'organizer_id' => $this->organizer->id,
        'start_date' => '2026-12-12 00:10:00',
        'end_date' => '2026-12-12 02:00:00',
        'qr_code' => 'dawn-qr',
        'program_scope' => 'all',
    ]);
    $this->travelTo(Carbon\Carbon::parse('2026-12-11 23:50:00'));
    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $early), [...$scan, 'qr_code' => 'dawn-qr'])->assertStatus(422);
    $this->travelTo(Carbon\Carbon::parse('2026-12-12 00:00:00'));
    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $early), [...$scan, 'qr_code' => 'dawn-qr'])->assertOk();
});

it('opens registration 15 or 30 minutes before the start, as chosen for each time slot', function () {
    $this->travelTo(Carbon\Carbon::parse('2026-12-08 09:00:00'));
    // (the orientation is on the day the tests run, which may be Dec 10: it must not hold that day's students)
    $this->activity->activityDays()->update(['status' => 'cancelled']);
    $slot = fn (int $session, string $start, string $end, array $more = []) => ['date' => '2026-12-10', 'session' => $session, 'start_time' => $start, 'end_time' => $end, ...$more];
    $form = fn (array ...$slots) => ['title' => 'Registration', 'schedule' => $slots, ...campusPin()];
    $minutes = fn () => ActivitySchedule::whereRelation('series', 'title', 'Registration')->firstOrFail()->days()->map->registrationMinutes()->all();

    // only 15 or 30; 30 when it is left out
    $this->actingAs($this->organizer)->post(route('activities.store'), $form($slot(1, '09:00', '11:00', ['registration_minutes' => 20])))
        ->assertSessionHasErrors('schedule.0.registration_minutes');
    $this->actingAs($this->organizer)->post(route('activities.store'), $form($slot(1, '09:00', '11:00'), $slot(2, '13:00', '15:00', ['registration_minutes' => 15])))
        ->assertSessionHasNoErrors();
    expect($minutes())->toBe([30, 15]);

    // left out on an edit, each keeps its own
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Registration')->firstOrFail();
    $this->actingAs($this->organizer)->put(route('activities.update', $activity), $form($slot(1, '09:00', '11:00', ['registration_minutes' => 15]), $slot(2, '13:00', '15:00')))
        ->assertSessionHasNoErrors();
    expect($minutes())->toBe([15, 15]);
    $this->actingAs($this->organizer)->put(route('activities.update', $activity), $form($slot(1, '09:00', '11:00'), $slot(2, '13:00', '15:00', ['registration_minutes' => 30])))
        ->assertSessionHasNoErrors();
    expect($minutes())->toBe([15, 30]);

    $activity = $activity->fresh();
    $this->actingAs($this->organizer)->get(route('activities.show', $activity))->assertInertia(fn (Assert $page) => $page
        ->where('activity.schedule.0.registration_minutes', 15)->where('activity.schedule.0.opens_display', '8:45 AM')
        ->where('activity.schedule.1.registration_minutes', 30)->where('activity.schedule.1.opens_display', '12:30 PM'));

    // each slot's QR code opens at its own time
    $url = route('activities.attendance.scan', $activity);
    foreach ([['08:44', '08:45', '8:45 AM'], ['12:29', '12:30', '12:30 PM']] as $index => [$early, $open, $shown]) {
        $scan = ['source' => 'qr', 'qr_code' => $activity->days()[$index]->qr_code, 'preflight' => 1, ...atCampus()];
        $this->travelTo(Carbon\Carbon::parse("2026-12-10 {$early}:00"));
        expect($this->actingAs($this->student)->postJson($url, $scan)->assertStatus(422)->json('action_message'))->toContain($shown);
        $this->travelTo(Carbon\Carbon::parse("2026-12-10 {$open}:00"));
        $this->actingAs($this->student)->postJson($url, $scan)->assertOk()->assertJson(['mode' => 'time-in']);
    }
});

it('refuses students outside the targeted programs', function () {
    $outsider = User::factory()->create();
    $outsider->addRole('Student');

    $this->actingAs($outsider)->get(route('student.activities.show', $this->activity))->assertNotFound();
    $this->actingAs($outsider)->postJson(route('activities.attendance.scan', $this->activity), ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertForbidden();
});

it('creates and updates activities with program targeting', function () {
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Seminar',
        'start_date' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i'),
        'program_scope' => 'specific',
        'program_ids' => [$this->program->id],
        ...campusPin(),
    ])->assertRedirect(route('activities.index'));

    $seminar = ActivitySchedule::whereRelation('series', 'title', 'Seminar')->firstOrFail();
    expect($seminar->programIds())->toBe([$this->program->id])
        ->and($seminar->isEligibleFor($this->student))->toBeTrue();

    $this->actingAs($this->organizer)->put(route('activities.update', $seminar), [
        'title' => 'Seminar (updated)',
        'start_date' => $seminar->start_date->format('Y-m-d\TH:i'),
        'end_date' => $seminar->end_date->format('Y-m-d\TH:i'),
        ...campusPin(),
        'status' => 'pending',
        'program_scope' => 'all',
    ])->assertRedirect(route('activities.show', $seminar));

    expect($seminar->fresh()->program_scope)->toBe('all')->and($seminar->fresh()->programIds())->toBe([])
        ->and(DB::table('activity_schedule_program')->where('activity_schedule_id', $seminar->id)->exists())->toBeFalse();
});

it('saves a schedule of separate days (Dec 5, 7, 10 and 20) and takes attendance only on them', function () {
    $this->travelTo('2026-12-01 09:00');
    $days = ['2026-12-05', '2026-12-07', '2026-12-10', '2026-12-20'];
    // the orientation (set up for today) is out of the way: it would hold the BSIT students on its day
    $this->activity->series->update(['archived_at' => now()]);

    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Workshop Series',
        'start_date' => '2026-12-05T08:00',
        'end_date' => '2026-12-20T12:00',
        'schedule' => array_map(fn ($date) => ['date' => $date, 'start_time' => '08:00', 'end_time' => '12:00'], $days),
        'program_scope' => 'all',
        ...campusPin(),
    ])->assertSessionHasNoErrors()->assertRedirect(route('activities.index'));

    $workshop = ActivitySchedule::whereRelation('series', 'title', 'Workshop Series')->firstOrFail();
    expect($workshop->dayDates())->toBe($days)->and($workshop->dayCount())->toBe(4);

    // a skipped day (Dec 6) takes no new Time In: the check-in still belongs to Dec 5, which is over
    $qr = $workshop->days()->first()->qr_code;
    $this->travelTo('2026-12-06 09:00');
    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $workshop), ['source' => 'qr', 'qr_code' => $qr, 'preflight' => 1, ...atCampus()])
        ->assertStatus(422)->assertJsonPath('action_message', 'Attendance for Day 1 (Dec 05) was only open on Dec 05, 2026.');

    // a held day (Dec 7) does, with its own QR code
    $this->travelTo('2026-12-07 08:10');
    $dayTwoQr = $workshop->days()->firstWhere(fn ($day) => $day->dateString() === '2026-12-07')->qr_code;
    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $workshop), ['source' => 'qr', 'qr_code' => $dayTwoQr, 'preflight' => 1, ...atCampus()])
        ->assertOk()->assertJson(['mode' => 'time-in']);
});

it('gives staff accounts a calendar colour: the role colour, each program head their own, or one chosen', function () {
    $base = ['first_name' => 'Staff', 'last_name' => 'Member', 'password' => 'Secret-Password-123'];
    $programs = Program::pluck('id')->take(1)->all();

    // the seeded staff have their role's colour
    expect($this->admin->fresh()->color)->toBe('#2563eb')
        ->and($this->organizer->fresh()->color)->toBe('#dc2626')
        ->and(User::where('email', 'participant@campustrack.test')->value('color'))->toBeNull();

    // automatic: an activity organizer red; a new program head a colour no other program head has (the seeded ones and the new one)
    $seededHeads = User::withRole('Program Head')->count();
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$base, 'id_number' => 'T-am2', 'email' => 'am2@example.com', 'role' => 'Activity Organizer'])->assertSessionHasNoErrors();
    expect(User::where('email', 'am2@example.com')->value('color'))->toBe('#dc2626');
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$base, 'id_number' => 'T-ph2', 'email' => 'ph2@example.com', 'role' => 'Program Head', 'program_ids' => $programs])->assertSessionHasNoErrors();
    $heads = User::withRole('Program Head')->pluck('color');
    expect($heads)->toHaveCount($seededHeads + 1)->and($heads->unique())->toHaveCount($seededHeads + 1);

    // chosen, and checked
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$base, 'id_number' => 'T-am3', 'email' => 'am3@example.com', 'role' => 'Activity Organizer', 'color' => '#ABCDEF'])->assertSessionHasNoErrors();
    expect(User::where('email', 'am3@example.com')->value('color'))->toBe('#abcdef');
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$base, 'id_number' => 'T-am4', 'email' => 'am4@example.com', 'role' => 'Activity Organizer', 'color' => 'red'])
        ->assertSessionHasErrors(['color' => 'Choose a colour (a hex code such as #2563eb).']);

    // an activity carries its creator's colour (the calendar)
    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('activities.0.organizer.color', '#dc2626')->where('activities.0.organizer.role', 'Activity Organizer')
            // the legend: by role, every program head on their own (by their programs) in their own colour
            ->where('legend.0.role', 'Administrator')->where('legend.0.colors', ['#2563eb'])
            ->where('legend.1.role', 'Activity Organizer')
            ->where('legend', fn ($legend) => collect($legend)->where('role', 'Program Head')->count() === $seededHeads + 1
                && collect($legend)->where('role', 'Program Head')->pluck('colors.0')->unique()->count() === $seededHeads + 1
                && collect($legend)->contains('label', 'BSHM, BSTM')));
});

it('bulk updates students\' program and year level from a CSV: upload, review, then save the chosen rows', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    app(EnrollmentService::class)->enrollCurrent($this->student, $this->program->id, 1);
    $same = User::factory()->student()->create(['id_number' => '2026-20001']);
    app(EnrollmentService::class)->enrollCurrent($same, $this->program->id, 2);

    $csv = implode("\n", [
        'ID Number,Program,Year Level',
        $this->student->id_number.',bshm,2nd Year',   // a change (program and year)
        '2026-20001,BSIT,2',                              // no change
        '9999-00000,BSIT,1',                              // no such account
        'EMP-0002,BSIT,1',                                // not a student
        ',BSIT,1',                                        // no ID number
        '2026-20001,XYZ,7',                               // twice in the file, bad program and year
    ]);
    $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

    // students cannot; the upload needs the guidelines ticked
    $this->actingAs($this->organizer)->post(route('admin.users.bulk-update'), ['bulk_file' => $file, 'guidelines_accepted' => 1])->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => $file])->assertSessionHasErrors('guidelines_accepted');

    $location = $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => $file, 'guidelines_accepted' => 1])
        ->assertRedirect()->headers->get('Location');
    $token = basename(parse_url($location, PHP_URL_PATH));

    $this->actingAs($this->admin)->get($location)
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/BulkUpdatePreview', false)
            ->where('counts', ['total' => 6, 'ready' => 1, 'unchanged' => 0, 'invalid' => 5])
            ->where('rows.0.status', 'ready')
            ->where('rows.0.name', $this->student->name)
            ->where('rows.0.current_program', 'BSIT')->where('rows.0.program', 'BSHM')->where('rows.0.year_level', 2)
            ->where('rows.1.errors', ['This ID number is in the file more than once.'])
            ->where('rows.2.errors', ['No account has this ID number.'])
            ->where('rows.3.errors', ['This account is not a student.'])
            ->where('rows.4.errors', ['The ID number is missing.'])
            ->where('rows.5.errors', ['This ID number is in the file more than once.', 'There is no program "XYZ" (use its abbreviation, e.g. BSIT).', 'The year level must be 1, 2, 3 or 4.']));

    // nothing saved yet; then the chosen rows (an invalid one chosen anyway is skipped)
    expect($this->student->fresh()->currentEnrollment->year_level)->toBe(1);
    // one UpdateStudentEnrollmentJob per student, in a job batch (the test queue runs them at once)
    $progress = $this->actingAs($this->admin)->post(route('admin.users.bulk-update.commit', $token), ['rows' => [2, 4]])->headers->get('Location');
    $batchId = basename(parse_url($progress, PHP_URL_PATH));
    expect($progress)->toBe(route('admin.users.bulk-update.progress', $batchId));

    $this->actingAs($this->admin)->get($progress)
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Users/BulkUpdateProgress', false)
            ->where('batch.total', 1)->where('batch.finished', true)->where('batch.updated', 1)->where('batch.failed', 0));

    $this->actingAs($this->admin)->get(route('admin.users.bulk-update.finish', $batchId))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success', '1 student updated (program and year level in the current semester). 1 skipped: they changed since the review.');
    // the result is shown once
    $this->actingAs($this->admin)->get(route('admin.users.bulk-update.finish', $batchId))->assertNotFound();

    $fresh = $this->student->fresh();
    expect($fresh->currentEnrollment->year_level)->toBe(2)
        ->and($fresh->currentEnrollment->program_id)->toBe($bshm->id)
        ->and($fresh->program_id)->toBe($bshm->id);

    // the review is gone once saved
    $this->actingAs($this->admin)->get($location)->assertNotFound();
});

it('reviews an unchanged student as no change, and refuses a file with the wrong header', function () {
    $this->travelTo('2026-10-01 09:00');
    app(EnrollmentService::class)->enrollCurrent($this->student, $this->program->id, 3);

    $good = UploadedFile::fake()->createWithContent('same.csv', "ID Number,Program,Year Level\n{$this->student->id_number},BSIT,3rd Year");
    $location = $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => $good, 'guidelines_accepted' => 1])->headers->get('Location');
    $this->actingAs($this->admin)->get($location)->assertInertia(fn (Assert $page) => $page->where('counts.unchanged', 1)->where('rows.0.status', 'unchanged'));

    $bad = UploadedFile::fake()->createWithContent('bad.csv', "Email,Program,Year\nx@example.com,BSIT,1");
    $this->actingAs($this->admin)->post(route('admin.users.bulk-update'), ['bulk_file' => $bad, 'guidelines_accepted' => 1])
        ->assertSessionHasErrors(['bulk_file' => 'The header row must be exactly: ID Number, Program, Year Level (and Section, if you like).']);

    $this->actingAs($this->admin)->get(route('admin.users.bulk-update.template', 'csv'))->assertOk()->assertDownload('saat-student-bulk-update-template.csv');
});

it('narrows the lists to a school year or one of its semesters', function () {
    $current = Semester::current();
    $year = $current->schoolYear()->with('semesters')->first();
    $other = $year->semesters->firstWhere('id', '!=', $current->id);
    expect($other)->not->toBeNull();

    // an activity in the other semester; the orientation is today (the current one)
    $day = $other->start_date->copy()->addDays(3)->setTime(9, 0);
    makeActivity(['title' => 'Other Term Talk', 'organizer_id' => $this->organizer->id, 'status' => 'pending', 'qr_code' => 'other-term', 'start_date' => $day, 'end_date' => $day->copy()->addHour()]);
    $titles = fn (array $query) => collect($this->actingAs($this->organizer)->get(route('activities.index', $query))->viewData('page')['props']['activities'])->pluck('title');

    expect($titles([]))->toContain('Orientation')->toContain('Other Term Talk')
        ->and($titles(['school_year' => $year->id]))->toContain('Orientation')->toContain('Other Term Talk')
        ->and($titles(['school_year' => $year->id, 'semester' => $current->id]))->toContain('Orientation')->not->toContain('Other Term Talk')
        ->and($titles(['school_year' => $year->id, 'semester' => $other->id]))->toContain('Other Term Talk')->not->toContain('Orientation');

    // the dropdowns' data and what is picked
    $this->actingAs($this->organizer)->get(route('activities.index', ['school_year' => $year->id, 'semester' => $current->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedSchoolYear', $year->id)->where('selectedSemester', $current->id)
            ->where('schoolYears', fn ($years) => collect($years)->contains(fn ($item) => $item['id'] === $year->id && count($item['semesters']) === 2)));

    // users: the students enrolled in it (staff left out)
    app(EnrollmentService::class)->enroll($this->student, $current, $this->program->id, 2);
    $users = fn (array $query) => collect($this->actingAs($this->admin)->get(route('admin.users.index', $query))->viewData('page')['props']['users'])->pluck('email');
    expect($users(['semester' => $current->id, 'school_year' => $year->id]))->toContain($this->student->email)->not->toContain($this->organizer->email)
        ->and($users(['semester' => $other->id, 'school_year' => $year->id]))->not->toContain($this->student->email)
        ->and($users([]))->toContain($this->organizer->email);

    // the report pages get the dropdowns too
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', ['school_year' => $year->id]))->assertInertia(fn (Assert $page) => $page->where('selectedSchoolYear', $year->id));
    $this->actingAs($this->organizer)->get(route('organizer.reports.activities', ['school_year' => $year->id]))->assertInertia(fn (Assert $page) => $page->has('schoolYears'));
    expect(Route::has('organizer.reports.participation'))->toBeFalse();
});

it('shows a student profile: About for administrators, About, Attendance Log and Analytics for organizers and program heads', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $hmStudent = User::factory()->student()->inProgram($bshm)->create();
    $url = route('students.profile', $this->student);

    // administrators: About only (no analytics), with a link to manage the account
    $this->actingAs($this->admin)->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Students/Profile', false)
            ->where('student.email', $this->student->email)
            ->where('student.program', 'BSIT')
            ->has('enrollments')
            // no attendance for administrators: no attendance log, no analytics
            ->where('attendanceLog', null)
            ->where('analytics', null)
            ->has('manageEnrollments.list')->has('manageEnrollments.semesters'));

    // activity organizers: the students of their activities, with the Analytics tab
    $this->actingAs($this->organizer)->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('attendanceLog')->has('analytics.stats')->has('analytics.analysis.rolling_attendance')->has('analytics.analysisWindow')->missing('analytics.history')->where('manageEnrollments', null));

    // program heads: the students of the programs they head
    $this->actingAs($head)->get(route('students.profile', $hmStudent))->assertOk()->assertInertia(fn (Assert $page) => $page->has('analytics.stats'));
    $this->actingAs($head)->get($url)->assertForbidden();

    // not students' profiles; and not for students
    $this->actingAs($this->admin)->get(route('students.profile', $this->organizer))->assertForbidden();
    $this->actingAs($this->student)->get(route('students.profile', $hmStudent))->assertForbidden();
});

it('shows My Profile like a student profile: the ID number and the enrollments', function () {
    $this->student->update(['id_number' => '2026-55555']);
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);

    $this->actingAs($this->student)->get(route('profile.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show', false)
            ->where('profile.id_number', '2026-55555')
            ->has('enrollments')
            // the check-ins are on the Attendance History page, not here
            ->missing('attendanceLog'));
});

it('saves report filters to a list and generates each one as a PDF, for activity organizers and program heads', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'attendance_date' => now()->toDateString(), 'check_in_time' => now(), 'status' => 'present']);
    $year = Semester::current()->schoolYear;
    $range = ['period' => 'dates', 'date_from' => now()->subMonth()->toDateString(), 'date_to' => now()->toDateString()];
    $term = ['period' => 'term', 'school_year' => $year->id, 'semester' => Semester::current()->id];

    // the page: the types, the programs (a program head: theirs), the school years and the saved filters
    $this->actingAs($this->organizer)->get(route('reports.generate'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Generate', false)->has('types', 4)->has('schoolYears')->has('filters', 0));
    $this->actingAs($head)->get(route('reports.generate'))
        ->assertInertia(fn (Assert $page) => $page->where('programs', fn ($programs) => collect($programs)->pluck('abbreviation')->sort()->values()->all() === ['BSHM', 'BSTM']));

    // every type, by either period: saved to the list, then its PDF shown in the page (inline)
    foreach (['attendance', 'activities', 'students', 'analytics'] as $type) {
        foreach ([$range, $term] as $period) {
            foreach ([$this->organizer, $head] as $user) {
                $id = $this->actingAs($user)->postJson(route('reports.filters.store'), ['type' => $type, ...$period])
                    ->assertCreated()->assertJsonPath('filter.type', $type)->json('filter.id');
                $response = queuedReport($user, route('reports.filters.generate', $id));
                $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
                expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue()
                    ->and($response->headers->get('Content-Disposition'))->toStartWith('inline');
                if ($type === 'analytics') {
                    // the By Year Level and By Program tables: a program head's are of their own programs only
                    [, $data] = app(ReportGeneratorController::class)->build($user, ReportFilter::find($id));
                    expect($data)->toHaveKeys(['byYearLevel', 'byProgram', 'byProgramYear']);
                    if ($user->is($head)) {
                        expect($data['byProgram']->pluck('label')->diff(['BSHM', 'BSTM']))->toBeEmpty();
                        expect($data['byProgramYear']->keys()->diff(['BSHM', 'BSTM']))->toBeEmpty();
                    }
                }
            }
        }
    }
    $this->actingAs($this->organizer)->get(route('reports.generate'))
        ->assertInertia(fn (Assert $page) => $page->has('filters', 8)->has('filters.0', fn (Assert $filter) => $filter->hasAll(['id', 'type_label', 'period_label', 'program', 'created_at'])->etc()));

    // a named one, downloaded
    $mine = ReportFilter::find($this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['name' => 'Whole year', 'type' => 'students', 'period' => 'term', 'school_year' => $year->id])
        ->assertCreated()->assertJsonPath('filter.name', 'Whole year')->assertJsonPath('filter.period_label', 'SY '.$year->name)->json('filter.id'));
    queuedReport($this->organizer, route('reports.filters.generate', $mine), download: true)->assertOk()->assertDownload();

    // the report pages offer the saved filters (their own), with the fields to apply
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary'))
        ->assertInertia(fn (Assert $page) => $page->has('savedReportFilters', 9)
            ->where('savedReportFilters.0.name', 'Whole year')->where('savedReportFilters.0.type', 'students')
            ->where('savedReportFilters.0.values.period', 'term')->where('savedReportFilters.0.values.school_year', $year->id));
    $this->actingAs($head)->get(route('program-head.analytics'))->assertInertia(fn (Assert $page) => $page->has('savedReportFilters', 8)->where('savedReportFilters', fn ($filters) => collect($filters)->doesntContain('name', 'Whole year')));

    // only its owner generates or deletes a filter
    $this->actingAs($head)->postJson(route('reports.filters.generate', $mine))->assertForbidden();
    $this->actingAs($head)->deleteJson(route('reports.filters.destroy', $mine))->assertForbidden();
    $this->actingAs($this->organizer)->deleteJson(route('reports.filters.destroy', $mine))->assertOk();
    expect(ReportFilter::find($mine->id))->toBeNull();

    // a program head only reports on their programs; students and administrators cannot
    $this->actingAs($head)->postJson(route('reports.filters.store'), ['type' => 'students', ...$range, 'program_id' => $this->program->id])
        ->assertStatus(422)->assertJsonValidationErrors(['program_id']);
    $this->actingAs($head)->postJson(route('reports.filters.store'), ['type' => 'students', ...$range, 'program_id' => $bshm->id])->assertCreated();
    $this->actingAs($this->student)->get(route('reports.generate'))->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'students', ...$range])->assertStatus(422)->assertJsonValidationErrors(['type']);

    // the filters are checked
    $this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['type' => 'nope', 'period' => 'dates'])
        ->assertStatus(422)->assertJsonValidationErrors(['type', 'date_from', 'date_to']);
    $this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['type' => 'students', 'period' => 'term'])
        ->assertStatus(422)->assertJsonValidationErrors(['school_year']);
});

it('generates a student report and an activity report as PDF from their pages, with the check-in photos', function () {
    Storage::fake('local');
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $hmStudent = User::factory()->student()->inProgram($bshm)->create();
    $hmActivity = makeActivity(['title' => 'HM Talk', 'organizer_id' => $head->id, 'status' => 'completed', 'qr_code' => 'hm-talk',
        'start_date' => now()->subDays(2), 'end_date' => now()->subDays(2)->addHour(), 'program_scope' => 'specific', 'program_ids' => [$bshm->id]]);

    // a check-in with its photo (a real image: the report shows it small)
    $photo = UploadedFile::fake()->image('face.jpg', 400, 300)->store(ActivityFiles::logs($this->activity), 'local');
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present', 'face_photo' => basename($photo)]);
    expect(PdfPhoto::thumb(Attendance::first()))->toStartWith('data:image/jpeg;base64,');

    $isPdf = fn ($response) => expect($response->assertOk()->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();

    // a student's report: organizers (their activities' students) and program heads (their programs')
    $isPdf(queuedReport($this->organizer, route('reports.students.generate', $this->student)));
    $isPdf(queuedReport($head, route('reports.students.generate', $hmStudent)));
    $this->actingAs($head)->postJson(route('reports.students.generate', $this->student))->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('reports.students.generate', $this->student))->assertForbidden();

    // an activity's report: organizers, and program heads for the activities open to their programs
    $isPdf(queuedReport($this->organizer, route('reports.activities.generate', $this->activity)));
    $isPdf(queuedReport($head, route('reports.activities.generate', $hmActivity)));
    $this->actingAs($head)->postJson(route('reports.activities.generate', $this->activity))->assertForbidden();
    $this->actingAs($this->student)->postJson(route('reports.activities.generate', $this->activity))->assertForbidden();
    queuedReport($this->organizer, route('reports.activities.generate', $this->activity), download: true)->assertDownload();

    // the queued report is only its maker's; no notice is sent
    $export = $this->actingAs($this->organizer)->postJson(route('reports.activities.generate', $this->activity))->json('export');
    $this->actingAs($head)->getJson(route('reports.exports.show', $export['id']))->assertNotFound();
    $this->actingAs($head)->get($export['url'])->assertNotFound();
    $this->actingAs($this->organizer)->getJson(route('reports.exports.show', $export['id']))->assertOk()->assertJsonPath('export.progress', 100);
    expect($this->organizer->notifications()->where('type', 'report')->exists())->toBeFalse();

    // its progress goes to the maker's page over Reverb, up to 100 %
    Event::fake([ReportProgressEvent::class]);
    $this->actingAs($this->organizer)->postJson(route('reports.activities.generate', $this->activity))->assertAccepted();
    Event::assertDispatched(ReportProgressEvent::class, fn ($event) => $event->userId === $this->organizer->id && $event->export['progress'] === 100 && $event->export['url'] !== null);
    expect((new ReportProgressEvent($this->organizer->id, []))->broadcastOn()[0]->name)->toBe('private-App.Models.User.'.$this->organizer->id);

    // reports have their own queue, so attendance and other jobs never wait behind one
    Queue::fake();
    $this->actingAs($this->organizer)->postJson(route('reports.activities.generate', $this->activity))->assertAccepted()->assertJsonPath('export.status', 'queued');
    Queue::assertPushedOn('reports', GenerateReportJob::class);

    // the PDF is made in the job and kept in pieces (the database cache takes about 1 MB at once), read back whole
    $big = random_bytes(1_600_000);
    ReportExports::savePdf('11111111-2222-4333-8444-555566667777', $big, 'big.pdf');
    expect(ReportExports::pdf('11111111-2222-4333-8444-555566667777'))->toBe([$big, 'big.pdf']);
});

it('manages users through profiles and their enrollments', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester of SY 2026-2027

    $ana = [
        'first_name' => 'Ana',
        'middle_name' => 'Reyes',
        'last_name' => 'Cruz',
        'suffix' => 'Jr.',
        'id_number' => '2026-77777',
        'email' => 'ana@example.com',
        'password' => 'Secret-Password-123',
        'role' => 'Student',
        'program_id' => $this->program->id,
    ];
    // an ID number of their own is needed (they sign in with it)
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'id_number' => '', 'year_level' => 2])->assertSessionHasErrors(['id_number' => 'The ID number field is required.']);
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'id_number' => $this->student->id_number, 'year_level' => 2])
        ->assertSessionHasErrors(['id_number' => 'This ID number is already used by another account.']);
    // a student needs a program and a year level
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'program_id' => null])
        ->assertSessionHasErrors(['program_id' => 'Choose the program of this student.', 'year_level' => 'Choose the year level of this student.']);
    $this->actingAs($this->admin)->post(route('admin.users.store'), $ana)->assertSessionHasErrors(['year_level' => 'Choose the year level of this student.']);
    $this->actingAs($this->admin)->post(route('admin.users.store'), [...$ana, 'year_level' => 2])->assertRedirect(route('admin.users.index'));

    $ana = User::where('email', 'ana@example.com')->firstOrFail();
    expect($ana->hasRole('Student'))->toBeTrue()
        ->and($ana->program_id)->toBe($this->program->id)
        ->and($ana->id_number)->toBe('2026-77777')
        ->and($ana->profile->first_name)->toBe('Ana')
        ->and($ana->profile->middle_name)->toBe('Reyes')
        ->and($ana->profile->suffix)->toBe('Jr.')
        ->and($ana->name)->toBe('Ana Reyes Cruz Jr.')
        ->and($ana->currentEnrollment->year_level)->toBe(2)
        ->and($ana->currentEnrollment->semester->label())->toBe('1st Semester, SY 2026-2027');

    // an activity organizer (or administrator) has no program, even when one is sent
    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'id_number' => 'EMP-7777', 'first_name' => 'Leo', 'last_name' => 'Tan', 'email' => 'leo@example.com', 'password' => 'Secret-Password-123',
        'role' => 'Activity Organizer', 'program_id' => $this->program->id,
    ])->assertSessionHasNoErrors();
    expect(User::where('email', 'leo@example.com')->firstOrFail()->program_id)->toBeNull();

    // in use: archived, not deleted
    $this->actingAs($this->admin)->delete(route('programs.destroy', $this->program))->assertSessionHas('success');
    expect($this->program->fresh()->isArchived())->toBeTrue();
});

it('gives a program head read-only attendance of the programs they hold', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    expect($head->headedPrograms->pluck('abbreviation')->all())->toBe(['BSHM', 'BSTM']);

    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $bstm = Program::where('abbreviation', 'BSTM')->firstOrFail();
    $student = User::factory()->student()->named('Hotel', 'Student')->create();
    $student->setProgram($bshm->id);

    $seminar = makeActivity([
        'title' => 'Hospitality Seminar',
        'organizer_id' => $this->organizer->id,
        'start_date' => now()->subDays(2),
        'end_date' => now()->subDays(2)->addHours(2),
        'status' => 'completed',
        'qr_code' => 'hm-seminar',
        'program_scope' => 'specific',
        'program_ids' => [$bshm->id],
    ]);
    Attendance::create(['activity_schedule_id' => $seminar->id, 'user_id' => $student->id, 'check_in_time' => now()->subDays(2), 'status' => 'present']);

    $this->actingAs($head)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Dashboard', false)
            ->has('programs', 2)
            ->where('summary.students', 1)
            ->where('summary.attended', 1)
            ->where('summary.attendance_rate', 100));

    // the BSIT-only orientation is not theirs
    $this->actingAs($head)->get(route('program-head.attendance'))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Attendance', false)
            ->where('activities', fn ($activities) => collect($activities)->pluck('title')->contains('Hospitality Seminar')
                && ! collect($activities)->pluck('title')->contains('Orientation')));

    $this->actingAs($head)->get(route('program-head.activity', $seminar))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Activity', false)
            ->has('roster', 1)
            ->where('roster.0.status', 'present')
            ->where('roster.0.program', 'BSHM'));
    $this->actingAs($head)->get(route('program-head.activity', $this->activity))->assertNotFound();

    $this->actingAs($head)->get(route('program-head.students'))
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Students', false)->has('students', 1));
    // narrowed to BSTM: nobody yet
    $this->actingAs($head)->get(route('program-head.students', ['program' => $bstm->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedProgram', $bstm->id)->has('students', 0));
    // narrowed to a year level (their enrollment in the current semester); a made-up one is ignored
    $level = $student->fresh()->currentEnrollment?->year_level;
    $other = $level === 4 ? 1 : 4;
    $this->actingAs($head)->get(route('program-head.students', ['year_level' => $other]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedYearLevel', $other)->has('students', 0));
    if ($level) {
        $this->actingAs($head)->get(route('program-head.students', ['year_level' => $level]))->assertInertia(fn (Assert $page) => $page->has('students', 1));
    }
    $this->actingAs($head)->get(route('program-head.students', ['year_level' => 9]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedYearLevel', null)->has('students', 1));

    // their own analytics: the seminar in the trend, BSHM in the program breakdown
    $this->actingAs($head)->get(route('program-head.analytics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Analytics', false)
            ->where('summary.attendance_rate', 100)
            ->has('trend', 1)
            ->where('trend.0.title', 'Hospitality Seminar')
            ->has('byYearLevel', 4)
            ->where('byProgram.0.label', 'BSHM')
            ->has('needsAttention', 1)
            ->where('analyses.0.user_id', $student->id)
            ->has('analyses.0.rolling_attendance')
            ->missing('analyses.0.predicted_attendance'));
    $this->actingAs($this->student)->get(route('program-head.analytics'))->assertForbidden();

    $this->actingAs($head)->get(route('program-head.students.analytics', $student))->assertOk();
    $this->actingAs($head)->get(route('program-head.students.analytics', $this->student))->assertForbidden();

    // other people's activities are not theirs to manage; students cannot open program head pages
    $this->actingAs($head)->get(route('activities.show', $seminar))->assertForbidden();
    $this->actingAs($this->student)->get(route('program-head.attendance'))->assertForbidden();
});

it('lets a program head create activities for the programs they head only', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $slot = [
        'start_date' => now()->addDays(6)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(6)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    // the form offers only their programs
    $own = Activity::create(['title' => 'Own', 'organizer_id' => $head->id]);
    $this->actingAs($head)->get(route('activities.series.show', $own))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('programs', fn ($programs) => collect($programs)->pluck('abbreviation')->sort()->values()->all() === ['BSHM', 'BSTM']));

    // not every program, and not someone else's program
    $this->actingAs($head)->post(route('activities.store'), ['title' => 'Open to all', 'program_scope' => 'all', ...$slot])
        ->assertSessionHasErrors('program_scope');
    $this->actingAs($head)->post(route('activities.store'), ['title' => 'BSIT too', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], ...$slot])
        ->assertSessionHasErrors('program_ids.0');

    $this->actingAs($head)->post(route('activities.store'), ['title' => 'HM Night', 'program_scope' => 'specific', 'program_ids' => [$bshm->id], ...$slot])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('activities.index'));
    $night = ActivitySchedule::whereRelation('series', 'title', 'HM Night')->firstOrFail();
    expect($night->organizer_id)->toBe($head->id)->and($night->programIds())->toBe([$bshm->id]);

    // they run it (list, page, edit) like an activity organizer; only theirs are listed
    $this->actingAs($head)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 1)->where('activities.0.title', 'HM Night'));
    $this->actingAs($head)->get(route('activities.show', $night))->assertOk();
    $this->actingAs($head)->put(route('activities.update', $night), ['title' => 'HM Night (moved)', 'status' => 'pending', 'program_scope' => 'specific', 'program_ids' => [$bshm->id], ...$slot])
        ->assertSessionHasNoErrors();
    expect($night->fresh()->title)->toBe('HM Night (moved)');
    $this->actingAs($head)->get(route('activities.show', $this->activity))->assertForbidden();

    // an activity organizer sees it on the calendar, not in their list
    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities', fn ($rows) => collect($rows)->pluck('title')->contains('HM Night (moved)'))
            ->where('series', fn ($rows) => ! collect($rows)->pluck('organizer.name')->contains($head->name) && collect($rows)->pluck('title')->contains($this->activity->series->title)));

    // the activity organizer's pages stay theirs
    $this->actingAs($head)->get(route('organizer.reports.summary'))->assertForbidden();
    $this->actingAs($head)->get(route('organizer.students.index'))->assertForbidden();
});

it('lets an administrator give a program head several programs', function () {
    $ids = Program::whereIn('abbreviation', ['BSN', 'BEED'])->pluck('id')->all();

    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'id_number' => 'EMP-9999',
        'first_name' => 'Nursing',
        'last_name' => 'Head',
        'email' => 'nursing.head@example.com',
        'password' => 'Password123!',
        'role' => 'Program Head',
    ])->assertSessionHasErrors(['program_ids' => 'Choose at least one program for this Program Head.']);

    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'id_number' => 'EMP-9999',
        'first_name' => 'Nursing',
        'last_name' => 'Head',
        'email' => 'nursing.head@example.com',
        'password' => 'Password123!',
        'role' => 'Program Head',
        'program_ids' => $ids,
    ])->assertSessionHasNoErrors();

    $head = User::where('email', 'nursing.head@example.com')->firstOrFail();
    expect($head->hasRole('Program Head'))->toBeTrue()
        ->and($head->headedPrograms->pluck('abbreviation')->sort()->values()->all())->toBe(['BEED', 'BSN'])
        ->and($head->program_id)->toBeNull();
});

it('adds the next school year automatically and finds the current semester by date', function () {
    // SY 2026-2027 (seeded) ends May 31, 2027: in September 2027 the next one is created by itself
    $this->travelTo('2027-09-15 09:00');
    expect(Semester::current()->label())->toBe('1st Semester, SY 2027-2028');

    $year = SchoolYear::where('name', '2027-2028')->firstOrFail();
    expect($year->start_date->toDateString())->toBe('2027-06-01')
        ->and($year->end_date->toDateString())->toBe('2028-05-31')
        ->and($year->semesters->map(fn (Semester $semester) => [$semester->term, $semester->start_date->toDateString(), $semester->end_date->toDateString()])->all())
        ->toBe([['first', '2027-06-01', '2027-12-31'], ['second', '2028-01-01', '2028-05-31']]);

    // the administrator adjusts the semester dates; the school year follows them
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), [
        'first_start' => '2027-08-01', 'first_end' => '2027-12-20', 'second_start' => '2028-01-05', 'second_end' => '2028-05-31',
    ])->assertSessionHasNoErrors();
    expect($year->fresh()->start_date->toDateString())->toBe('2027-08-01');

    // they may not overlap another school year
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), [
        'first_start' => '2027-05-01', 'first_end' => '2027-12-20', 'second_start' => '2028-01-05', 'second_end' => '2028-05-31',
    ])->assertSessionHasErrors('first_start');

    // the list shows the upcoming school year too (its semesters can be edited ahead of time)
    $this->actingAs($this->admin)->get(route('admin.school-years.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Admin/SchoolYears/Index', false)
            ->has('schoolYears', 3)
            ->where('current', '1st Semester, SY 2027-2028')
            ->where('schoolYears.0.name', '2028-2029')
            ->where('schoolYears.0.phase', 'upcoming')
            ->where('schoolYears.1.phase', 'current')
            ->where('schoolYears.2.phase', 'ended'));

    $next = SchoolYear::where('name', '2028-2029')->firstOrFail();
    $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $next), [
        'first_start' => '2028-08-01', 'first_end' => '2028-12-20', 'second_start' => '2029-01-08', 'second_end' => '2029-05-30',
    ])->assertSessionHasNoErrors();
    expect($next->semesters()->where('term', 'second')->first()->start_date->toDateString())->toBe('2029-01-08');

    // years later, every missing school year is added
    $this->travelTo('2030-02-10 09:00');
    expect(Semester::current()->label())->toBe('2nd Semester, SY 2029-2030')
        ->and(SchoolYear::orderBy('start_date')->pluck('name')->all())->toBe(['2026-2027', '2027-2028', '2028-2029', '2029-2030', '2030-2031']);
});

it('keeps a student enrollment history with their previous programs and year levels', function () {
    $this->travelTo('2027-09-15 09:00');
    $current = Semester::current(); // 1st semester of SY 2027-2028, added automatically
    $previous = Semester::whereHas('schoolYear', fn ($query) => $query->where('name', '2026-2027'))->where('term', 'first')->firstOrFail();
    $bsba = Program::where('abbreviation', 'BSBA')->firstOrFail();

    // only the current semester is added (last school year's enrollment is from beforeEach: BSIT)
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->student), [
        'semester_id' => $previous->id, 'program_id' => $this->program->id, 'year_level' => 1, 'status' => 'enrolled',
    ])->assertSessionHasErrors(['semester_id' => 'Only the current semester can be added.']);
    $this->student->enrollments()->where('semester_id', $previous->id)->update(['year_level' => 1]);
    // now: shifted to 2nd year BSBA (the current semester changes the current program)
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->student), [
        'semester_id' => $current->id, 'program_id' => $bsba->id, 'year_level' => 2, 'status' => 'enrolled',
    ])->assertSessionHasNoErrors();

    $student = $this->student->fresh();
    expect($student->program_id)->toBe($bsba->id)
        ->and($student->currentEnrollment->year_level)->toBe(2)
        ->and($student->enrollments->map(fn (Enrollment $enrollment) => [$enrollment->semester->label(), $enrollment->program->abbreviation, $enrollment->year_level])->all())
        ->toBe([['1st Semester, SY 2027-2028', 'BSBA', 2], ['1st Semester, SY 2026-2027', 'BSIT', 1]]);

    $this->actingAs($this->admin)->get(route('students.profile', $student))
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Students/Profile', false)
            ->has('manageEnrollments.list', 2)
            ->where('manageEnrollments.list.0.is_current', true)
            ->where('manageEnrollments.list.1.program', 'BSIT'));
});

it('validates semester dates so school years stay in order and today stays covered', function () {
    $this->travelTo('2027-09-15 09:00');
    Semester::current(); // adds SY 2027-2028 (current) and 2028-2029 (upcoming)
    $current = SchoolYear::where('name', '2027-2028')->firstOrFail();
    $ended = SchoolYear::where('name', '2026-2027')->firstOrFail();
    $put = fn (SchoolYear $year, array $dates) => $this->actingAs($this->admin)->put(route('admin.school-years.semesters.update', $year), array_combine(
        ['first_start', 'first_end', 'second_start', 'second_end'],
        $dates,
    ));

    $put($ended, ['2026-08-01', '2026-12-31', '2027-01-01', '2027-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2026-2027 has ended, so its dates can no longer be changed.']);
    $put($current, ['2027-08-01', '2027-07-01', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_end' => 'The 1st semester must end after it starts.']);
    $put($current, ['2027-08-01', '2028-01-10', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['second_start' => 'The 2nd semester must start after the 1st semester ends.']);
    $put($current, ['2027-08-01', '2027-08-10', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_end' => 'A semester must last at least 30 days.']);
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2029-05-31'])->assertSessionHasErrors(['second_end' => 'The 2nd semester of SY 2027-2028 must end in 2028.']);
    $put($current, ['2027-05-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2026-2027 ends on May 31, 2027, so the 1st semester must start after that.']);
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2028-06-15'])->assertSessionHasErrors(['second_end' => 'SY 2028-2029 starts on Jun 01, 2028, so the 2nd semester must end before that.']);
    $put($current, ['2027-10-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'SY 2027-2028 has already started, so the 1st semester must start on or before today.']);
    $put($current, ['2027-x-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasErrors(['first_start' => 'Enter a valid date.']);

    // a valid change, with a break between the semesters
    $put($current, ['2027-08-01', '2027-12-20', '2028-01-05', '2028-05-31'])->assertSessionHasNoErrors();

    // during the break the upcoming 2nd semester counts as current, so enrollment keeps working
    $this->travelTo('2027-12-28 09:00');
    expect(Semester::current()->label())->toBe('2nd Semester, SY 2027-2028');
});

it('limits activities to year levels, for all programs or specific ones', function () {
    $this->travelTo('2026-10-01 09:00'); // inside the seeded 1st semester of SY 2026-2027
    $semester = Semester::current();
    $enroll = fn (User $student, int $level) => app(EnrollmentService::class)->enroll($student, $semester, $this->program->id, $level);

    $first = User::factory()->student()->create();
    $enroll($first, 1);
    $third = User::factory()->student()->create();
    $enroll($third, 3);

    $slot = fn (int $days) => [
        'start_date' => now()->addDays($days)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays($days)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    // every program, but only 1st and 2nd year (saved sorted, without duplicates)
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Freshman Orientation', 'program_scope' => 'all', 'year_levels' => [2, 1], ...$slot(3),
    ])->assertSessionHasNoErrors();
    // BSIT, only 3rd year
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Capstone Briefing', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [3], ...$slot(4),
    ])->assertSessionHasNoErrors();
    // there is no 5th year
    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Nope', 'program_scope' => 'all', 'year_levels' => [5], ...$slot(5),
    ])->assertSessionHasErrors('year_levels.0');

    $orientation = ActivitySchedule::whereRelation('series', 'title', 'Freshman Orientation')->firstOrFail();
    $capstone = ActivitySchedule::whereRelation('series', 'title', 'Capstone Briefing')->firstOrFail();

    expect($orientation->audienceLevels())->toBe([1, 2])
        ->and($orientation->isEligibleFor($first))->toBeTrue()
        ->and($orientation->isEligibleFor($third))->toBeFalse()
        ->and($capstone->isEligibleFor($first))->toBeFalse()
        ->and($capstone->isEligibleFor($third))->toBeTrue()
        ->and(ActivitySchedule::availableTo($first->fresh())->get()->pluck('title')->all())->toContain('Freshman Orientation')->not->toContain('Capstone Briefing')
        ->and(ActivitySchedule::availableTo($third->fresh())->get()->pluck('title')->all())->toContain('Capstone Briefing')->not->toContain('Freshman Orientation');
});

it('uploads, shows, replaces and removes an activity poster and venue photo', function () {
    Storage::fake('local');
    $slot = [
        'start_date' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'),
        'end_date' => now()->addDays(3)->setTime(11, 0)->format('Y-m-d\TH:i'),
        ...campusPin(),
    ];

    $this->actingAs($this->organizer)->post(route('activities.store'), [
        'title' => 'Poster Night', ...$slot,
        'poster' => UploadedFile::fake()->image('poster.jpg', 600, 800),
        'venue_photo' => UploadedFile::fake()->image('venue.png', 800, 450),
    ])->assertSessionHasNoErrors();

    $activity = ActivitySchedule::whereRelation('series', 'title', 'Poster Night')->firstOrFail();
    // only the file names are saved; the files are in the activity's folder
    expect($activity->poster)->not->toContain('/');
    // the venue photo is the day's (each day can be held somewhere else)
    $venue = fn () => $activity->fresh()->days()->first()->venue_photo;
    Storage::disk('local')->assertExists([$activity->imagePath($activity->poster), $activity->imagePath($venue())]);

    // the pages get the image URLs; staff and the students it is open to can load them
    $this->actingAs($this->student)->get(route('student.activities.show', $activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.poster_url', fn ($url) => str_contains($url, '/images/poster'))
            ->where('activity.venue_photo_url', fn ($url) => str_contains($url, '/images/venue')));
    $this->actingAs($this->student)->get(route('activities.image', [$activity, 'poster']))->assertOk();
    $this->actingAs($this->organizer)->get(route('activities.image', [$activity, 'venue']))->assertOk();
    $this->get(route('activities.image', [$activity, 'other']))->assertNotFound();

    // not an image
    $this->actingAs($this->organizer)->post(route('activities.update', $activity), [
        '_method' => 'PUT', 'title' => 'Poster Night', 'status' => 'pending', ...$slot, 'poster' => UploadedFile::fake()->create('poster.pdf', 10),
    ])->assertSessionHasErrors('poster');

    // replace the poster (the old file is deleted) and remove the venue photo
    $oldPoster = $activity->imagePath($activity->poster);
    $oldVenue = $activity->imagePath($venue());
    $this->actingAs($this->organizer)->post(route('activities.update', $activity), [
        '_method' => 'PUT', 'title' => 'Poster Night', 'status' => 'pending', ...$slot,
        'poster' => UploadedFile::fake()->image('new-poster.jpg', 600, 800),
        'remove_venue_photo' => 1,
    ])->assertSessionHasNoErrors();

    $activity->refresh();
    Storage::disk('local')->assertMissing([$oldPoster, $oldVenue]);
    Storage::disk('local')->assertExists($activity->imagePath($activity->poster));
    expect($venue())->toBeNull();

    // deleting the activity deletes its images
    $poster = $activity->imagePath($activity->poster);
    $this->actingAs($this->organizer)->delete(route('activities.destroy', $activity));
    Storage::disk('local')->assertMissing($poster);
    expect(Storage::disk('local')->directories('activities'))->toBe([]);
});

it('counts each activity once in the rolling average, all of its schedules and days together', function () {
    $this->travelTo('2026-10-01 09:00');
    $student = User::factory()->student()->create();
    app(EnrollmentService::class)->enroll($student, Semester::current(), $this->program->id, 2);
    $days = fn (array $offsets) => collect($offsets)->map(fn (int $offset) => [
        'date' => now()->addDays($offset)->format('Y-m-d'), 'starts_at' => now()->addDays($offset)->setTime(8, 0), 'ends_at' => now()->addDays($offset)->setTime(10, 0),
    ])->all();
    $schedule = function (string $title, array $offsets, ?int $series = null) use ($days) {
        $schedule = makeActivity(['title' => $title, 'organizer_id' => $this->organizer->id, 'status' => 'completed', ...($series ? ['activity_id' => $series] : [])]);
        $schedule->syncSchedule($days($offsets));

        return $schedule->fresh();
    };
    $attend = fn (ActivitySchedule $schedule, array $offsets) => collect($offsets)->each(fn (int $offset) => Attendance::create([
        'activity_schedule_id' => $schedule->id, 'user_id' => $student->id, 'attendance_date' => now()->addDays($offset)->format('Y-m-d'),
        'check_in_time' => now()->addDays($offset)->setTime(8, 5), 'status' => 'present',
    ]));

    // activity 1: schedule 1 of 3 days + schedule 2 of 4 days, 6 of the 7 attended
    $fest = $schedule('Sports Fest', [-20, -19, -18]);
    $fest2 = $schedule('Sports Fest', [-15, -14, -13, -12], $fest->activity_id);
    $attend($fest, [-20, -19, -18]);
    $attend($fest2, [-15, -14, -13]);
    // activity 2: schedule 1 of 1 day + schedule 2 of 2 days, 2 of the 3 attended
    $seminar = $schedule('Seminar', [-10]);
    $seminar2 = $schedule('Seminar', [-8, -7], $seminar->activity_id);
    $attend($seminar, [-10]);
    $attend($seminar2, [-8]);

    $analysis = app(AttendanceAnalysisService::class)->analyzeUser($student->fresh()->load(['program', 'currentEnrollment', 'attendances']));

    // two records, not ten days: (6/7 + 2/3) / 2 = (85.71 + 66.67) / 2
    expect($analysis)->activities_analyzed->toBe(2)->rolling_attendance->toBe(76.19);
    expect(collect($analysis['window'])->map(fn (array $record) => [$record['title'], $record['status'], $record['attended'], $record['days']])->all())
        ->toBe([['Sports Fest', 'partial', 6, 7], ['Seminar', 'partial', 2, 3]]);
});

it('analyzes attendance with the rolling average, counting missed activities as absences (no prediction)', function () {
    $this->travelTo('2026-10-01 09:00');
    $student = User::factory()->student()->create();
    app(EnrollmentService::class)->enroll($student, Semester::current(), $this->program->id, 2);

    // oldest first: present three times, then two activities missed (no check-in at all)
    foreach (['present', 'present', 'present', null, null] as $index => $status) {
        $past = makeActivity([
            'title' => 'Week '.($index + 1), 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => 'week-'.$index,
            'start_date' => now()->subDays(10 - $index), 'end_date' => now()->subDays(10 - $index)->addHour(),
        ]);
        if ($status) {
            Attendance::create(['activity_schedule_id' => $past->id, 'user_id' => $student->id, 'check_in_time' => $past->start_date, 'status' => $status]);
        }
    }

    $analysis = app(AttendanceAnalysisService::class)->analyzeUser($student->fresh()->load(['program', 'currentEnrollment', 'attendances']));

    expect($analysis)
        ->activities_analyzed->toBe(5)
        ->rolling_attendance->toBe(60.0)                 // (1 + 1 + 1 + 0 + 0) / 5
        ->trend->toBe('declining')                       // newer half 33% vs older half 100%
        ->confidence->toBe('high')
        ->consecutive_absences->toBe(2);
    expect(collect($analysis['window'])->pluck('status')->all())->toBe(['present', 'present', 'present', 'absent', 'absent'])
        // data analytics only: no predicted attendance, risk or trend adjustment
        ->and($analysis)->not->toHaveKeys(['predicted_attendance', 'risk', 'trend_adjustment']);

    // stage 6: the moving average (100 + 100 + 100 + 0 + 0) / 5 = 60% is below the 75% threshold, and declining
    expect($analysis)
        ->threshold->toBe(75.0)
        ->below_threshold->toBeTrue()
        ->flag_reason->toBe('Moving average attendance of 60% over the last 5 activities is below the 75% threshold, and participation is declining.');

    // the flag is for staff only: the student gets no alert on their dashboard or in the bell
    $this->actingAs($student)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('Student/Dashboard', false)->missing('attendanceAlert'));
    $this->actingAs($student)->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('items', fn ($items) => ! collect($items)->contains(fn ($item) => $item['type'] === 'attendance-alert')));

    // the pages get it from the server (no ML API any more)
    $this->actingAs($this->organizer)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('mlApiUrl')
            ->where('analyses', fn ($analyses) => collect($analyses)->contains(fn ($row) => $row['user_id'] === $student->id && $row['below_threshold'] === true)));
    $this->actingAs($this->organizer)->get(route('organizer.students.analytics', $student))
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Analytics/Student', false)
            ->where('analysis.rolling_attendance', 60)
            ->has('analysisWindow', 5));

    expect(Route::has('admin.model.index'))->toBeFalse();

    // a student who attends is not flagged
    $regular = User::factory()->student()->create();
    app(EnrollmentService::class)->enroll($regular, Semester::current(), $this->program->id, 2);
    foreach (ActivitySchedule::whereRelation('series', 'title', 'like', 'Week %')->get() as $past) {
        Attendance::create(['activity_schedule_id' => $past->id, 'user_id' => $regular->id, 'check_in_time' => $past->start_date, 'status' => 'present']);
    }
    expect(app(AttendanceAnalysisService::class)->analyzeUser($regular->fresh()->load(['program', 'currentEnrollment', 'attendances'])))
        ->below_threshold->toBeFalse()
        ->flag_reason->toBeNull();
});

it('shows students every activity they attended in their attendance history', function () {
    foreach (range(1, 12) as $index) {
        $past = makeActivity([
            'title' => 'Event '.$index, 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => 'event-'.$index,
            'start_date' => now()->subDays(20 - $index), 'end_date' => now()->subDays(20 - $index)->addHour(),
        ]);
        Attendance::create(['activity_schedule_id' => $past->id, 'user_id' => $this->student->id, 'check_in_time' => $past->start_date, 'status' => 'present']);
    }

    // all 12 (no longer only the latest 10), newest first
    $this->actingAs($this->student)->get(route('student.history'))
        ->assertInertia(fn (Assert $page) => $page->component('Student/History', false)
            ->has('history', 12)
            ->where('history.0.activity_title', 'Event 12'));
});

it('validates the report and user filters with form requests and shapes the rows with resources', function () {
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);

    // filtered attendance report: AttendanceReportRequest + AttendanceReportResource
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', ['status' => 'present', 'program_id' => $this->program->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Attendance', false)
            ->has('attendances', 1)
            ->where('attendances.0.student', $this->student->name)
            ->where('attendances.0.program', 'BSIT')
            ->where('attendances.0.status', 'present')
            ->where('attendances.0.has_photo_out', false)
            ->missing('attendances.0.distance')
            ->missing('attendances.0.method')
            ->where('filters', ['program_id' => $this->program->id, 'status' => 'present']));

    // bad filters are rejected, not silently ignored
    $this->actingAs($this->organizer)->from(route('organizer.reports.attendance'))
        ->get(route('organizer.reports.attendance', ['status' => 'sleeping', 'date_from' => '2026-12-01', 'date_to' => '2026-11-01']))
        ->assertRedirect(route('organizer.reports.attendance'))
        ->assertSessionHasErrors(['status', 'date_to']);
    $this->actingAs($this->organizer)->from(route('organizer.reports.activities'))
        ->get(route('organizer.reports.activities', ['status' => 'unknown']))->assertSessionHasErrors('status');
    $this->actingAs($this->admin)->from(route('admin.users.index'))
        ->get(route('admin.users.index', ['role' => 'Wizard']))->assertSessionHasErrors('role');

    // activities report (ActivityReportResource) and the users list filtered by role (UserResource)
    $this->actingAs($this->organizer)->get(route('organizer.reports.activities', ['status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 1)->where('activities.0.title', 'Orientation')->where('activities.0.attendances_count', 1));
    $this->actingAs($this->admin)->get(route('admin.users.index', ['role' => 'Student']))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->isNotEmpty()
            && collect($users)->every(fn ($user) => collect($user['roles'])->pluck('name')->contains('Student'))));

    // enrollment and semester dates go through their requests too
    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->student), ['year_level' => 9])
        ->assertSessionHasErrors(['semester_id', 'program_id', 'year_level']);
});

it('never sends the activity QR code to students', function () {
    $pages = [
        route('dashboard') => 'activities',
        route('student.activities.index') => 'activities',
        route('student.scanner') => 'activities',
    ];

    foreach ($pages as $url => $prop) {
        $this->actingAs($this->student)->get($url)
            ->assertInertia(fn (Assert $page) => $page->where($prop, fn ($activities) => collect($activities)->isNotEmpty()
                && collect($activities)->every(fn ($activity) => ! array_key_exists('qr_code', $activity))));
    }

    $this->actingAs($this->student)->get(route('student.activities.show', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->component('Student/Activity', false)
            ->missing('activity.qr_code')
            ->missing('activity.schedule.0.qr_code')
            ->missing('activity.qr_generated'));

    // staff still get it (their QR card)
    $this->actingAs($this->organizer)->get(route('activities.show', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->where('activity.qr_code', 'abc123'));
});

it('accepts a rough location that places the student inside the activity area', function () {
    $activity = makeActivity([
        'title' => 'Big Area', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'big-area',
        'start_date' => now()->subMinutes(5), 'end_date' => now()->addHours(2),
        'latitude' => 6.9200, 'longitude' => 122.0700, 'geofence_radius' => 5000,
    ]);
    $url = route('activities.attendance.scan', $activity);
    $scan = ['source' => 'qr', 'qr_code' => 'big-area', 'preflight' => 1];
    $north = fn (float $meters) => 6.9200 + $meters / 111320; // that many metres north of the venue

    // 2.0 km away with ±279 m (the laptop reading), and 4.9 km away with ±1.5 km: placed inside 5 km, so accepted
    $this->actingAs($this->student)->postJson($url, [...$scan, 'latitude' => $north(2000), 'longitude' => 122.0700, 'accuracy' => 279])
        ->assertOk()->assertJson(['preflight' => true]);
    $this->actingAs($this->student)->postJson($url, [...$scan, 'latitude' => $north(4900), 'longitude' => 122.0700, 'accuracy' => 1500])
        ->assertOk()->assertJson(['preflight' => true]);

    // 5.1 km away with ±279 m: placed outside, but too rough to say they are not inside
    $this->actingAs($this->student)->postJson($url, [...$scan, 'latitude' => $north(5100), 'longitude' => 122.0700, 'accuracy' => 279])
        ->assertStatus(422)->assertJsonFragment(['message' => 'Your location accuracy is too low to confirm you are at the activity. Move to an area with a clearer signal and try again.']);

    // a precise reading outside is still refused
    $this->actingAs($this->student)->postJson($url, [...$scan, 'latitude' => $north(6000), 'longitude' => 122.0700, 'accuracy' => 20])
        ->assertStatus(422)->assertJsonFragment(['message' => 'You are outside the attendance area. Please move closer to the activity location and try again.']);
});

it('stores notifications: each user their own rows, read and deleted one by one or all at once', function () {
    // three reminders for the organizer and the admin each
    $notify = fn () => Notification::insert(collect([$this->organizer, $this->admin])->map(fn (User $user) => [
        'user_id' => $user->id, 'type' => 'upcoming', 'title' => 'Orientation starts soon', 'body' => 'Orientation', 'created_at' => now(), 'updated_at' => now(),
    ])->all());
    foreach (range(1, 3) as $index) {
        $notify();
    }

    $items = fn (User $user) => collect($this->actingAs($user)->get(route('notifications.index'))->viewData('page')['props']['items']);
    $mine = $items($this->organizer)->pluck('id');
    expect($mine)->toHaveCount(3)
        ->and($items($this->organizer)->first())->toMatchArray(['type' => 'upcoming', 'read' => false])
        ->and($this->organizer->notifications()->count())->toBe(3);
    $this->actingAs($this->organizer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('notificationsUnread', 3));

    // read: one (opening it), then all
    $this->actingAs($this->organizer)->postJson(route('notifications.read', $mine[0]))->assertOk();
    expect($this->organizer->unreadNotifications()->count())->toBe(2);
    $this->actingAs($this->organizer)->postJson(route('notifications.read-all'))->assertOk();
    expect($this->organizer->unreadNotifications()->count())->toBe(0)
        ->and($this->admin->unreadNotifications()->count())->toBe(3);

    // delete one (an API call: JSON with what was deleted and the bell's refreshed list)
    $this->actingAs($this->organizer)->deleteJson(route('notifications.destroy', $mine[0]))
        ->assertOk()
        ->assertJson(['message' => 'Notification deleted.', 'deleted' => [$mine[0]]])
        ->assertJsonCount(2, 'notifications');

    // someone else's (or a made-up) notification cannot be deleted or read
    $adminsOwn = $items($this->admin)->first()['id'];
    $this->actingAs($this->organizer)->deleteJson(route('notifications.destroy', $adminsOwn))->assertNotFound();
    $this->actingAs($this->organizer)->postJson(route('notifications.read', 999999))->assertNotFound();
    $this->actingAs($this->organizer)->postJson('/notifications/made-up/read')->assertNotFound();

    // all of them: the rows are deleted; the admin's stay
    $this->actingAs($this->organizer)->deleteJson(route('notifications.clear'))
        ->assertOk()
        ->assertJson(['message' => '2 notifications deleted.', 'notifications' => []]);
    expect($this->organizer->notifications()->count())->toBe(0)
        ->and($items($this->admin))->toHaveCount(3);
    $this->actingAs($this->organizer)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('notifications', []));

    // new ones still come in
    $notify();
    expect($items($this->organizer))->toHaveCount(1);
});

it('deletes every notification, more than the page lists', function () {
    foreach (range(1, 120) as $index) {
        Notification::create(['user_id' => $this->organizer->id, 'type' => 'time-in', 'title' => "Student {$index} timed in", 'body' => 'Orientation']);
    }
    $this->actingAs($this->organizer)->get(route('notifications.index'))->assertInertia(fn (Assert $page) => $page->has('items', 100));

    $this->actingAs($this->organizer)->deleteJson(route('notifications.clear'))
        ->assertOk()->assertJson(['message' => '120 notifications deleted.', 'notifications' => []]);
    expect($this->organizer->notifications()->count())->toBe(0);
});

it('notifies about activity days starting within 24 hours, once per day', function () {
    $start = now()->addHours(5)->startOfHour();
    $soon = makeActivity([
        'title' => 'Evening Forum', 'organizer_id' => $this->organizer->id, 'status' => 'pending', 'qr_code' => 'forum',
        'start_date' => $start, 'end_date' => $start->copy()->addHour(),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $this->student->setProgram($this->program->id);
    $outsider = User::factory()->student()->create();
    $outsider->setProgram(Program::where('abbreviation', 'BSHM')->value('id'));

    expect(Notifications::remindUpcoming())->toBe(1);
    $titles = fn (User $user) => $user->notifications()->pluck('title');
    expect($titles($this->organizer))->toContain('Evening Forum starts soon')
        ->and($titles($this->admin))->not->toContain('Evening Forum starts soon')
        ->and($titles($this->student))->toContain('Evening Forum starts soon')
        ->and($titles($outsider))->not->toContain('Evening Forum starts soon');

    // once: running it again sends nothing more
    expect(Notifications::remindUpcoming())->toBe(0)
        ->and($this->organizer->notifications()->count())->toBe(1)
        ->and($soon->days()->first()->fresh()->reminded_at)->not->toBeNull();
});

it('limits how often requests can be sent', function () {
    $this->freezeTime(); // the waits below are exact
    $scan = route('activities.attendance.scan', $this->activity);

    // the check-in (ScanAttendanceRequest): 10 a minute, then a JSON 429 that says how long to wait
    foreach (range(1, 10) as $attempt) {
        $this->actingAs($this->student)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertOk();
    }
    $this->actingAs($this->student)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJson(['message' => 'Too many requests. Please wait 1 minute and try again.']);

    // another user has their own count
    $other = User::factory()->student()->create();
    $other->setProgram($this->program->id);
    $this->actingAs($other)->postJson($scan, ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])->assertOk();

    // any other submit (the web group's backstop): 60 a minute, then a 429 that says how long to wait
    foreach (range(1, 60) as $attempt) {
        $this->actingAs($this->organizer)->deleteJson(route('notifications.clear'))->assertOk();
    }
    $this->actingAs($this->organizer)->deleteJson(route('notifications.clear'))
        ->assertStatus(429)
        ->assertJson(['message' => 'Too many requests. Please wait 1 minute and try again.']);

    // page views are never counted
    $this->actingAs($this->organizer)->get(route('notifications.index'))->assertOk();

    // each request class has its own window: 5 user imports in 10 minutes (ImportUsersRequest)
    foreach (range(1, 5) as $attempt) {
        $this->actingAs($this->admin)->from(route('admin.users.index'))->post(route('admin.users.import'), [])->assertSessionHasErrors();
    }
    $this->actingAs($this->admin)->from(route('admin.users.index'))->post(route('admin.users.import'), [])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Please wait 10 minutes'));

    // the report page is not limited
    foreach (range(1, 12) as $attempt) {
        $this->actingAs($this->organizer)->get(route('organizer.reports.attendance'))->assertOk();
    }
});

it('puts encrypted activity ids in page addresses, for staff and students', function () {
    $key = $this->activity->getRouteKey();
    expect($key)->not->toBe((string) $this->activity->id)->toMatch('/^[A-Za-z0-9_-]{22}$/');
    expect(route('activities.show', $this->activity))->toEndWith('/activities/'.$key);
    expect(route('student.activities.show', $this->activity))->toEndWith('/student/activities/'.$key);

    // the encrypted address opens the page; the plain number or a changed key is "not found"
    $this->actingAs($this->organizer)->get('/activities/'.$key)->assertOk();
    $this->actingAs($this->organizer)->get('/activities/'.$this->activity->id)->assertNotFound();
    $this->actingAs($this->organizer)->get('/activities/'.substr($key, 0, -3).'abc')->assertNotFound();
    // the old staff addresses (before the pages left /admin) still open them
    $this->actingAs($this->organizer)->get('/admin/activities/'.$key.'?tab=map')->assertRedirect('/activities/'.$key.'?tab=map');
    $this->actingAs($this->organizer)->get('/admin/reports/attendance')->assertRedirect('/organizer/reports/attendance');
    $this->actingAs($this->organizer)->get('/admin/students')->assertRedirect('/organizer/students');
    $this->actingAs($this->student)->get('/student/activities/'.$key)->assertOk();
    // a QR code printed before the pages moved from /participant to /student still opens it, with its code
    $this->actingAs($this->student)->get('/participant/activities/'.$key.'?scan=1&code=abc')->assertRedirect('/student/activities/'.$key.'?code=abc&scan=1');
    $this->actingAs($this->student)->get('/student/activities/'.$this->activity->id)->assertNotFound();

    // the pages build their links from the activity's id, which is the encrypted key
    $this->actingAs($this->student)->get(route('student.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($activities) => collect($activities)->contains('id', $key)
            && collect($activities)->every(fn ($activity) => ! is_int($activity['id']))));
});

it('shows students their profile and lets them change only their profile picture', function () {
    Storage::fake('local');

    $this->actingAs($this->student)->get(route('profile.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Show', false)
            ->where('profile.name', $this->student->name)
            ->where('profile.email', $this->student->email)
            ->where('profile.avatar_url', null));

    // their details are not edited here any more
    $this->actingAs($this->student)->patch('/profile', ['name' => 'Changed', 'email' => 'changed@campustrack.test'])->assertStatus(405);
    expect($this->student->fresh()->name)->not->toBe('Changed');

    // the picture: an API call, stored privately, shown everywhere (auth.user) and served to signed-in users
    $url = $this->actingAs($this->student)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['message' => 'Profile picture updated.'])->json('avatar_url');
    $student = $this->student->fresh();
    expect($student->profile->avatar)->not->toContain('/');
    $path = $student->avatarPath();
    expect($path)->toStartWith('profiles/');
    Storage::disk('local')->assertExists($path);
    $this->actingAs($this->student)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.user.avatar_url', $url));
    $this->actingAs($this->organizer)->get($url)->assertOk();
    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));

    // one saved in the folder used before is still found
    Storage::disk('local')->move($path, 'avatars/'.basename($path));
    expect($student->avatarPath())->toBe('avatars/'.basename($path));
    Storage::disk('local')->move('avatars/'.basename($path), $path);

    // not an image
    $this->actingAs($this->student)->postJson(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertStatus(422)->assertJsonValidationErrors('photo');

    // removed: the file is deleted
    $this->actingAs($this->student)->deleteJson(route('profile.photo.destroy'))->assertOk()->assertJson(['avatar_url' => null]);
    Storage::disk('local')->assertMissing($path);
    expect($this->student->fresh()->profile->avatar)->toBeNull();
});

it('deletes a schedule or activity with no attendance, and archives an activity that has attendance records', function () {
    // no linked data: deleted
    $empty = makeActivity(['title' => 'Empty Event', 'organizer_id' => $this->organizer->id, 'status' => 'pending', 'qr_code' => 'empty', 'start_date' => now()->addDay(), 'end_date' => now()->addDay()->addHour()]);
    $this->actingAs($this->organizer)->deleteJson(route('activities.destroy', $empty))->assertOk()
        ->assertJsonPath('message', 'Schedule '.$empty->schedule_no.' deleted.');
    // (its activity stays, to be held another time)
    expect(ActivitySchedule::find($empty->id))->toBeNull()->and($empty->series->fresh())->not->toBeNull();
    $this->actingAs($this->organizer)->get(route('activities.index'))->assertOk();
    $this->actingAs($this->organizer)->get(route('activities.series.show', $empty->series))->assertOk();
    $this->actingAs($this->organizer)->deleteJson(route('activities.series.destroy', $empty->series))->assertOk();
    expect($empty->series->fresh())->toBeNull();

    // attendance linked: not deleted; archived, the records kept
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);
    $this->actingAs($this->organizer)->deleteJson(route('activities.destroy', $this->activity))->assertStatus(422);
    $this->actingAs($this->organizer)->deleteJson(route('activities.series.destroy', $this->activity->series))->assertStatus(422);
    $this->actingAs($this->organizer)->postJson(route('activities.series.archive', $this->activity->series))
        ->assertOk()->assertJsonPath('message', fn (string $message) => str_contains($message, 'archived'));
    expect($this->activity->fresh()->isArchived())->toBeTrue()
        ->and(Attendance::forActivity($this->activity->id)->count())->toBe(1);

    // staff: out of the list, in the Archived tab
    $key = $this->activity->getRouteKey();
    $seriesKey = $this->activity->series->getRouteKey();
    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'active')->missing('archivedCount')
            ->where('series', fn ($rows) => ! collect($rows)->contains('id', $seriesKey))->where('activities', fn ($rows) => ! collect($rows)->contains('id', $key)));
    $this->actingAs($this->organizer)->get(route('activities.index', ['view' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('view', 'archived')->where('series', fn ($rows) => collect($rows)->contains('id', $seriesKey)));

    // students: not listed, not opened, no check-in
    $this->actingAs($this->student)->get(route('student.activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($rows) => ! collect($rows)->contains('id', $key)));
    $this->actingAs($this->student)->get(route('student.activities.show', $this->activity))->assertNotFound();
    $this->actingAs($this->student)->postJson(route('activities.attendance.scan', $this->activity), ['source' => 'qr', 'qr_code' => 'abc123', 'preflight' => 1, ...atCampus()])
        ->assertStatus(422)->assertJson(['message' => 'This activity is archived and no longer takes attendance.']);
    // ...but the attendance stays in their history
    $this->actingAs($this->student)->get(route('student.history'))->assertInertia(fn (Assert $page) => $page->has('history', 1));

    // restored: back in the lists
    $this->actingAs($this->organizer)->postJson(route('activities.series.restore', $this->activity->series))->assertOk();
    expect($this->activity->fresh()->isArchived())->toBeFalse();
    $this->actingAs($this->student)->get(route('student.activities.show', $this->activity))->assertOk();
});

it('turns user accounts on and off with a switch, and hides the signed-in admin from the list', function () {
    // the list leaves out the signed-in administrator, and shows each account's status
    $this->actingAs($this->admin)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => ! collect($users)->contains('id', $this->admin->id)
            && collect($users)->firstWhere('id', $this->student->id)['activate'] === true));

    // off: the account cannot sign in, and is signed out if it was signed in
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->student), ['active' => false])
        ->assertOk()->assertJson(['activate' => false]);
    // (the account as a request loads it: fresh from the database)
    $this->actingAs($this->student->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->post(route('login'), ['email' => $this->student->email, 'password' => 'Password123!'])
        ->assertSessionHasErrors(['email' => 'This account is deactivated. Contact the administrator.']);
    $this->assertGuest();

    // on again: signs in
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->student), ['active' => true])->assertOk()->assertJson(['activate' => true]);
    auth()->logout();
    $this->post(route('login'), ['email' => $this->student->email, 'password' => 'Password123!'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->student);

    // not one's own account, not by non-administrators, and the value must be a yes / no
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->admin), ['active' => false])->assertStatus(422);
    $this->actingAs($this->admin)->patchJson(route('admin.users.active', $this->student), ['active' => 'maybe'])->assertStatus(422);
    $this->actingAs($this->organizer)->patchJson(route('admin.users.active', $this->student), ['active' => false])->assertForbidden();
});

it('deletes only accounts with nothing linked to them', function () {
    $fresh = User::factory()->student()->create();
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);

    // the list says which accounts can be deleted: attendance or organized activities keep an account
    $this->actingAs($this->admin)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page->where('users', fn ($users) => collect($users)->firstWhere('id', $fresh->id)['deletable'] === true
            && collect($users)->firstWhere('id', $this->student->id)['deletable'] === false
            && collect($users)->firstWhere('id', $this->organizer->id)['deletable'] === false));

    // linked: refused (deactivate instead)
    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->student))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Deactivate it instead'));
    expect(User::find($this->student->id))->not->toBeNull();

    // nothing linked: deleted
    $this->actingAs($this->admin)->delete(route('admin.users.destroy', $fresh))->assertRedirect(route('admin.users.index'));
    expect(User::find($fresh->id))->toBeNull();
});

it('filters every report page by a school year / semester or a date range, and a program', function () {
    $year = Semester::current()->schoolYear;
    Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'attendance_date' => now()->toDateString(), 'check_in_time' => now(), 'status' => 'present']);
    $today = now()->toDateString();
    $long = now()->subYears(5)->toDateString();
    $range = fn (string $from, string $to) => ['period' => 'dates', 'date_from' => $from, 'date_to' => $to];

    // a date range: what it holds, and the bar gets it back
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', $range($today, $today)))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('attendances', 1)->where('selectedPeriod', 'dates')->where('selectedDateFrom', $today)->where('selectedDateTo', $today));
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', $range($long, $long)))
        ->assertInertia(fn (Assert $page) => $page->has('attendances', 0)->where('summary.total_attendance', 0));
    $this->actingAs($this->organizer)->get(route('organizer.reports.activities', $range($long, $long)))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('activities', 0)->has('programs'));
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary', $range($long, $long)))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('totals.activities', 0)->where('totals.attendances', 0)->where('analyses', []));
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary', $range($today, $today)))
        ->assertInertia(fn (Assert $page) => $page->where('totals.attendances', 1));

    // a school year / semester
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary', ['school_year' => $year->id, 'semester' => Semester::current()->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'term')->where('selectedSemester', Semester::current()->id)->where('totals.attendances', 1));

    // a program: another program's students are left out
    $other = Program::where('abbreviation', 'BSHM')->value('id');
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary', ['program_id' => $other]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.program_id', $other)->where('totals.attendances', 0));

    // the analytics pages take the period too
    $this->actingAs($this->organizer)->get(route('organizer.analytics', $range($long, $long)))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('activityCount', 0)->where('selectedPeriod', 'dates'));
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $this->actingAs($head)->get(route('program-head.analytics', $range($today, $today)))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'dates'));
});

it('remembers the report filter between the report pages, until it is reset', function () {
    $long = now()->subYears(5)->toDateString();
    $bshm = Program::where('abbreviation', 'BSHM')->value('id');

    // applied on one report page...
    $this->actingAs($this->organizer)->get(route('organizer.reports.summary', ['period' => 'dates', 'date_from' => $long, 'date_to' => $long, 'program_id' => $bshm]))->assertOk();

    // ...the others open with it (the program too, also as Analytics' ?program)
    $this->get(route('organizer.reports.attendance'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'dates')->where('selectedDateFrom', $long)->where('filters.program_id', $bshm));
    $this->get(route('organizer.reports.activities'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'dates')->where('activities', []));
    $this->get(route('organizer.analytics'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'dates')->where('activityCount', 0));

    // applying "everything" is a filter too: it replaces the remembered one
    $this->get(route('organizer.reports.summary', ['period' => 'term']))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'term')->where('selectedSchoolYear', null)->where('filters', []));
    $this->get(route('organizer.reports.attendance'))
        ->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'term')->where('selectedDateFrom', null));

    // reset: forgotten, and the page opens without it
    $this->get(route('organizer.reports.summary', ['period' => 'dates', 'date_from' => $long]));
    $this->get(route('organizer.reports.summary', ['reset' => 1]))->assertRedirect(route('organizer.reports.summary'));
    $this->get(route('organizer.reports.activities'))->assertInertia(fn (Assert $page) => $page->where('selectedPeriod', 'term'));
});

it('gives administrators a report of the users, and no attendance', function () {
    $long = now()->subYears(5)->toDateString();
    ActivityLog::record($this->student, 'auth', 'login.failed', 'Failed sign-in for a test');

    // Users: the accounts, by role and program; new accounts in the period
    $this->actingAs($this->admin)->get(route('admin.system-reports.users'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Reports/Users', false)
            ->where('totals.accounts', User::count())->has('byRole')->has('byProgram')->has('newAccounts')->has('schoolYears'));
    $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['period' => 'dates', 'date_from' => $long, 'date_to' => $long]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.new', 0)->where('newAccounts', [])->where('totals.accounts', User::count()));

    // the administrators' only
    $this->actingAs($this->organizer)->get(route('admin.system-reports.users'))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('admin.activity-logs.index'))->assertForbidden();

    // an activity's attendance: the one who created it, not administrators (system administrators) nor the other organizers
    $attendance = Attendance::create(['activity_schedule_id' => $this->activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);
    $this->actingAs($this->admin)->get(route('activities.show', $this->activity))->assertForbidden();
    $this->actingAs($this->admin)->getJson(route('activities.attendance.updates', $this->activity))->assertForbidden();
    $this->actingAs($this->admin)->get(route('activities.attendance.photo', [$this->activity, $attendance]))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('activities.show', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->has('attendanceLogs', 1));
    $other = User::factory()->organizer()->create(['already_updated_profile' => true, 'already_updated_password' => true]);
    $this->actingAs($other)->get(route('activities.show', $this->activity))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('attendanceLogs', null));
    $this->actingAs($other)->getJson(route('activities.attendance.updates', $this->activity))->assertForbidden();
    $this->actingAs($other)->get(route('activities.attendance.photo', [$this->activity, $attendance]))->assertForbidden();

    // an administrator's activity: its attendance is the activity organizers' (not the administrator's)
    $theirs = makeActivity(['title' => 'Flag Ceremony', 'organizer_id' => $this->admin->id, 'start_date' => now()->subMinutes(10), 'end_date' => now()->addHour(), 'status' => 'active', 'qr_code' => 'adm1', 'program_scope' => 'all']);
    Attendance::create(['activity_schedule_id' => $theirs->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present']);
    $this->actingAs($other)->get(route('activities.show', $theirs))->assertInertia(fn (Assert $page) => $page->has('attendanceLogs', 1));

});

it('lets administrators generate their own reports: user accounts, and activity logs', function () {
    $year = Semester::current()->schoolYear;

    // their types only (no attendance); an organizer has no admin types
    $this->actingAs($this->admin)->get(route('reports.generate'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('types', fn ($types) => collect($types)->pluck('value')->all() === ['users', 'logs']));
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'attendance', 'period' => 'term', 'school_year' => $year->id])
        ->assertStatus(422)->assertJsonValidationErrors(['type']);
    $this->actingAs($this->organizer)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id])
        ->assertStatus(422)->assertJsonValidationErrors(['type']);

    foreach (['users', 'logs'] as $type) {
        foreach ([['period' => 'term', 'school_year' => $year->id], ['period' => 'dates', 'date_from' => now()->subMonth()->toDateString(), 'date_to' => now()->toDateString()]] as $period) {
            $id = $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => $type, ...$period])->assertCreated()->json('filter.id');
            $response = queuedReport($this->admin, route('reports.filters.generate', $id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
        }
    }
});

it('narrows the administrators reports by role, and by program only for program heads and students', function () {
    $other = Program::where('abbreviation', '!=', 'BSIT')->firstOrFail();
    ActivityLog::record($this->student, 'auth', 'login.failed', 'Failed sign-in for a test');

    // Users: the students (of a program); a program with another role is ignored
    $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['role' => 'Student']))
        ->assertInertia(fn (Assert $page) => $page->where('totals.accounts', User::withRole('Student')->count())->where('filters.role', 'Student')->has('roles')->has('programRoles'));
    $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['role' => 'Student', 'program_id' => $this->program->id]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.accounts', User::withRole('Student')->inProgram($this->program->id)->count())->has('byProgram', 1));
    $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['role' => 'Administrator', 'program_id' => $this->program->id]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.accounts', User::withRole('Administrator')->count())->missing('filters.program_id')->where('byProgram', []));

    // the Activity Logs report: what the students (of the program) did, in the period
    $today = ['period' => 'dates', 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString()];
    $logs = fn (...$whose) => app(SystemReportService::class)->logs(now()->startOfDay(), now()->endOfDay(), ...$whose);
    expect($logs('Student', $this->program->id)['totals']['failed_sign_ins'])->toBe(1)
        ->and($logs('Student', $this->program->id)['entries']->pluck('action'))->toContain('login.failed')
        ->and($logs('Student', $other->id)['totals']['entries'])->toBe(0)
        ->and($logs('Administrator')['totals']['failed_sign_ins'])->toBe(0)
        ->and($logs()['entries'])->toHaveCount(LogEntry::count())
        ->and(app(SystemReportService::class)->logs(now()->subYears(5), now()->subYears(4))['totals']['entries'])->toBe(0);

    // Activity Logs: by role too
    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', [...$today, 'role' => 'Student', 'program_id' => $this->program->id]))
        ->assertInertia(fn (Assert $page) => $page->where('entries', fn ($entries) => collect($entries)->pluck('action')->contains('login.failed')));
    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', [...$today, 'role' => 'Administrator']))
        ->assertInertia(fn (Assert $page) => $page->where('entries', fn ($entries) => ! collect($entries)->pluck('action')->contains('login.failed')));

    // a saved filter: the role, and the program only for program heads and students
    $year = Semester::current()->schoolYear;
    $students = $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Student', 'program_id' => $this->program->id])
        ->assertCreated()->assertJsonPath('filter.role', 'Student')->assertJsonPath('filter.program', 'BSIT')->json('filter.id');
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'logs', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Administrator', 'program_id' => $this->program->id])
        ->assertCreated()->assertJsonPath('filter.role', 'Administrator')->assertJsonPath('filter.program', null);
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Nobody'])
        ->assertStatus(422)->assertJsonValidationErrors(['role']);
    queuedReport($this->admin, route('reports.filters.generate', $students))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // students: and a year level (this semester's); kept only for students
    $level = $this->student->currentEnrollment()->value('year_level');
    $other = collect(array_keys(Enrollment::YEAR_LEVELS))->first(fn ($value) => $value !== $level);
    if ($level) {
        $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['role' => 'Student', 'year_level' => $level]))
            ->assertInertia(fn (Assert $page) => $page->where('filters.year_level', $level)->where('totals.accounts', User::withRole('Student')->whereHas('currentEnrollment', fn ($query) => $query->where('year_level', $level))->count()));
        expect($logs('Student', null, $level)['totals']['failed_sign_ins'])->toBe(1);
    }
    expect($logs('Student', null, $other)['totals']['failed_sign_ins'])->toBe(0);
    $this->actingAs($this->admin)->get(route('admin.system-reports.users', ['role' => 'Administrator', 'year_level' => 1]))
        ->assertInertia(fn (Assert $page) => $page->missing('filters.year_level'));
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Student', 'year_level' => 2])
        ->assertCreated()->assertJsonPath('filter.year_level', 2)->assertJsonPath('filter.year_level_label', '2nd Year');
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Administrator', 'year_level' => 2])
        ->assertCreated()->assertJsonPath('filter.year_level', null);
    $this->actingAs($this->admin)->postJson(route('reports.filters.store'), ['type' => 'users', 'period' => 'term', 'school_year' => $year->id, 'role' => 'Student', 'year_level' => 9])
        ->assertStatus(422)->assertJsonValidationErrors(['year_level']);
});

it('updates one student per queued job and reports a student that can no longer be updated', function () {
    $this->travelTo('2026-10-01 09:00');
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $service = app(StudentBulkUpdateService::class);
    $row = fn (User $user) => ['row' => 2, 'id_number' => $user->id_number, 'name' => $user->name, 'user_id' => $user->id, 'program' => 'BSHM', 'program_id' => $bshm->id, 'year_level' => 3];

    (new UpdateStudentEnrollmentJob($row($this->student)))->handle($service);
    expect($this->student->fresh()->currentEnrollment->year_level)->toBe(3)
        ->and($this->student->fresh()->program_id)->toBe($bshm->id);

    // not a student any more: recorded as a failure, nothing saved
    expect($service->updateStudent($row($this->organizer)))->toMatchArray(['id_number' => $this->organizer->id_number, 'error' => 'This account no longer exists or is not a student.']);
});

it('lists what each card of the attendance report counts', function () {
    $start = now()->subDays(2)->setTime(9, 0);
    $past = makeActivity(['title' => 'Past Talk', 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => 'past',
        'start_date' => $start, 'end_date' => $start->copy()->addHour(), 'program_scope' => 'specific', 'program_ids' => [$this->program->id]]);
    [$late, $absent] = [User::factory()->student()->inProgram($this->program)->create(), User::factory()->student()->inProgram($this->program)->create()];
    foreach ([[$past, $this->student, 'present'], [$past, $late, 'late'], [$this->activity, $this->student, 'late']] as [$activity, $user, $status]) {
        Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $user->id, 'check_in_time' => $activity->start_date, 'status' => $status]);
    }
    $students = User::withRole('Student')->inProgram($this->program->id)->count();

    // the running activity's check-in is in the records, but not counted yet; the two lists come when asked for
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance'))
        ->assertInertia(fn (Assert $page) => $page->has('attendances', 3)->missing('absences')->missing('rates')
            ->where('attendances', fn ($rows) => collect($rows)->where('counted', true)->count() === 2)
            ->where('summary.total_attendance', 2)->where('summary.late', 1)->where('summary.absent', $students - 2));
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance'), partial('Shared/Reports/Attendance', 'absences,rates'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('absences', fn ($rows) => count($rows) === $students - 2
                && collect($rows)->pluck('student')->contains($absent->name)
                && collect($rows)->pluck('student')->intersect([$this->student->name, $late->name])->isEmpty())
            ->has('rates', 1)->where('rates.0.activity', 'Past Talk')->where('rates.0.expected', $students)->where('rates.0.attended', 2)->where('rates.0.absent', $students - 2));

    // with the filter: another program has none
    $other = Program::where('abbreviation', '!=', 'BSIT')->firstOrFail();
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', ['program_id' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->where('summary.absent', 0));
    $this->actingAs($this->organizer)->get(route('organizer.reports.attendance', ['program_id' => $other->id]), partial('Shared/Reports/Attendance', 'absences,rates'))
        ->assertInertia(fn (Assert $page) => $page->where('absences', [])->where('rates', []));
});

it('lists what the cards of the users report and the activity log count', function () {
    User::factory()->student()->create(['activate' => false]);
    $this->actingAs($this->admin)->get(route('admin.system-reports.users'))->assertInertia(fn (Assert $page) => $page->missing('accounts')->where('totals.inactive', 1));
    $this->actingAs($this->admin)->get(route('admin.system-reports.users'), partial('Admin/Reports/Users', 'accounts'))
        ->assertInertia(fn (Assert $page) => $page->has('accounts', User::count())->where('accounts', fn ($rows) => collect($rows)->where('activate', false)->count() === 1));

    ActivityLog::record($this->student, 'auth', 'login', 'Signed in');
    ActivityLog::record($this->student, 'auth', 'login.failed', 'Failed sign-in');
    ActivityLog::record($this->admin, 'users', 'users.store', 'Created a user');
    $totals = $this->actingAs($this->admin)->get(route('admin.activity-logs.index'))->viewData('page')['props']['totals'];
    foreach (['changes', 'sign_ins', 'failed_sign_ins'] as $kind) {
        expect($totals[$kind])->toBeGreaterThan(0);
        $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['show' => $kind]))
            ->assertInertia(fn (Assert $page) => $page->where('total', $totals[$kind])->has('entries', $totals[$kind])->where('filters.show', $kind));
    }
    $this->actingAs($this->admin)->get(route('admin.activity-logs.index', ['show' => 'nothing']))->assertSessionHasErrors('show');
});

it('lists the days the cards of a student count', function () {
    foreach ([3 => 'late', 2 => null] as $ago => $status) {
        $start = now()->subDays($ago)->setTime(9, 0);
        $past = makeActivity(['title' => "Talk {$ago}", 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => "talk-{$ago}",
            'start_date' => $start, 'end_date' => $start->copy()->addHour(), 'program_scope' => 'specific', 'program_ids' => [$this->program->id]]);
        if ($status) {
            Attendance::create(['activity_schedule_id' => $past->id, 'user_id' => $this->student->id, 'check_in_time' => $start, 'status' => $status]);
        }
    }
    $this->actingAs($this->organizer)->get(route('students.profile', $this->student))
        ->assertInertia(fn (Assert $page) => $page->where('analytics.stats.eligible', 2)->where('analytics.stats.attended', 1)->where('analytics.stats.missed', 1)
            ->where('analytics.days', fn ($days) => collect($days)->pluck('status', 'activity')->all() === ['Talk 2' => 'absent', 'Talk 3' => 'late']));
});

it('works out the rolling average of each program and each year level over their last activities', function () {
    $head = User::where('email', 'programhead@campustrack.test')->firstOrFail();
    $bshm = Program::where('abbreviation', 'BSHM')->firstOrFail();
    $student = User::factory()->student()->named('Hotel', 'Student')->create();
    $student->setProgram($bshm->id);

    // six seminars, a day apart: attended the three oldest, missed the three newest
    foreach (range(6, 1) as $daysAgo) {
        $seminar = makeActivity([
            'title' => "Seminar {$daysAgo}",
            'organizer_id' => $this->organizer->id,
            'start_date' => now()->subDays($daysAgo),
            'end_date' => now()->subDays($daysAgo)->addHours(2),
            'status' => 'completed',
            'qr_code' => "hm-seminar-{$daysAgo}",
            'program_scope' => 'specific',
            'program_ids' => [$bshm->id],
        ]);
        if ($daysAgo > 3) {
            Attendance::create(['activity_schedule_id' => $seminar->id, 'user_id' => $student->id, 'check_in_time' => now()->subDays($daysAgo), 'status' => 'present']);
        }
    }

    // the window is the last 5: 100, 100, 0, 0, 0
    $level = $student->fresh()->currentEnrollment?->year_level;
    $this->actingAs($head)->get(route('program-head.analytics'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ProgramHead/Analytics', false)
            ->has('programRolling', 1)
            ->where('programRolling.0.label', 'BSHM')
            ->where('programRolling.0.activities_analyzed', 5)
            ->where('programRolling.0.rolling_attendance', 40)
            ->where('programRolling.0.trend', 'declining')
            ->where('programRolling.0.below_threshold', true)
            ->has('yearLevelRolling', $level ? 1 : 0)
            // By Program and Year Level: BSHM only, with the same year level as above
            ->has('programYearRolling', 1)->where('programYearRolling.0.program', 'BSHM')->has('programYearRolling.0.groups', $level ? 1 : 0)
            ->when($level, fn (Assert $page) => $page->where('yearLevelRolling.0.label', Enrollment::YEAR_LEVELS[$level])
                ->where('yearLevelRolling.0.rolling_attendance', 40)
                ->where('programYearRolling.0.groups.0.label', Enrollment::YEAR_LEVELS[$level])
                ->where('programYearRolling.0.groups.0.rolling_attendance', 40)));
});

it('queues each QR attendance as its own job, saved at the time of the scan, and ignores a double scan', function () {
    Storage::fake('local');
    Queue::fake();
    $url = route('activities.attendance.scan', $this->activity);
    $scan = ['source' => 'qr', 'qr_code' => 'abc123', ...atCampus(), 'agreed' => '1'];

    $this->actingAs($this->student)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['success' => true, 'mode' => 'time-in', 'status' => 'late']);
    // queued, not saved yet
    Queue::assertPushed(ProcessQRAttendanceJob::class, 1);
    expect(Attendance::where('user_id', $this->student->id)->exists())->toBeFalse();

    // the same student again before the job ran: not queued twice
    $this->actingAs($this->student)->post($url, [...$scan, 'face_photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
        ->assertStatus(409)->assertJson(['message' => 'Your attendance is already being recorded.']);
    Queue::assertPushed(ProcessQRAttendanceJob::class, 1);

    // the job saves it at the time of the scan, even when it runs later
    $job = Queue::pushed(ProcessQRAttendanceJob::class)->first();
    $this->travel(10)->minutes();
    $job->handle();
    $attendance = Attendance::where('user_id', $this->student->id)->sole();
    expect($attendance->check_in_time->toIso8601String())->toBe($job->scan['scanned_at'])
        ->and($attendance->status)->toBe('late')
        ->and($attendance->face_photo)->not->toBeNull()
        ->and(Storage::disk('local')->exists(ActivityFiles::logs($this->activity).'/'.$attendance->face_photo))->toBeTrue();

    // a copy of it that got queued anyway changes nothing, and its photo is not kept
    $copy = new ProcessQRAttendanceJob([...$job->scan, 'face_photo' => 'copy.jpg']);
    Storage::disk('local')->put(ActivityFiles::logs($this->activity).'/copy.jpg', 'x');
    $copy->handle();
    expect(Attendance::where('user_id', $this->student->id)->count())->toBe(1)
        ->and(Storage::disk('local')->exists(ActivityFiles::logs($this->activity).'/copy.jpg'))->toBeFalse();
});

it('adds another enrollment in the same semester for a student who shifts: the newest is their program', function () {
    $semester = Semester::current();
    $bsba = Program::where('abbreviation', 'BSBA')->firstOrFail();
    $before = $this->student->enrollments()->count();

    $this->actingAs($this->admin)->post(route('admin.users.enrollments.store', $this->student), [
        'semester_id' => $semester->id, 'program_id' => $bsba->id, 'year_level' => 2, 'status' => 'enrolled',
    ])->assertSessionHasNoErrors();

    $student = $this->student->fresh();
    expect($student->enrollments()->count())->toBe($before + 1)
        ->and($student->enrollments()->where('semester_id', $semester->id)->count())->toBe(2)
        ->and($student->program_id)->toBe($bsba->id)
        ->and($student->currentEnrollment->year_level)->toBe(2)
        ->and(User::with('currentEnrollment', 'program')->find($student->id)->currentEnrollment->program_id)->toBe($bsba->id)
        ->and($bsba->users()->whereKey($student->id)->exists())->toBeTrue()
        ->and($this->program->users()->whereKey($student->id)->exists())->toBeFalse();
});

it('only adds enrollments: they are not edited nor removed', function () {
    $enrollment = $this->student->enrollments()->firstOrFail();

    // no route removes one
    expect(Route::has('admin.users.enrollments.destroy'))->toBeFalse();
    $this->actingAs($this->admin)->delete('/admin/users/'.$this->student->id.'/enrollments/'.$enrollment->id)->assertNotFound();

    // the admin edits the student's account from their profile
    $this->get(route('students.profile', $this->student))->assertInertia(fn (Assert $page) => $page->has('manageEnrollments'));
    $this->get(route('admin.users.edit', $this->student))->assertOk();
});

it('capitalizes a new account\'s name and ID number, and starts its password as "{ID number}-{LAST NAME}"', function () {
    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'id_number' => ' emp-4242 ', 'first_name' => 'maria  clara', 'middle_name' => 'de los santos', 'last_name' => 'dela cruz-McDonald',
        'email' => 'maria@example.com', 'role' => 'Activity Organizer',
    ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Maria Clara De Los Santos Dela Cruz-McDonald was created. Their password is EMP-4242-DELACRUZ-MCDONALD until they change it.');

    $maria = User::where('email', 'maria@example.com')->firstOrFail();
    expect($maria->id_number)->toBe('EMP-4242')
        ->and($maria->profile->last_name)->toBe('Dela Cruz-McDonald')
        ->and(Hash::check('EMP-4242-DELACRUZ-MCDONALD', $maria->password))->toBeTrue();

    // the same ID number in small letters is taken
    $this->post(route('admin.users.store'), ['id_number' => 'emp-4242', 'first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.com', 'role' => 'Activity Organizer'])
        ->assertSessionHasErrors('id_number');
});
