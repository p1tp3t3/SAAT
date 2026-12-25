<?php

use App\Events\KioskScanEvent;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Kiosk;
use App\Models\Program;
use App\Models\User;
use App\Services\EnrollmentService;
use App\Support\KioskLink;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** Attendance by ID number at the kiosk (a student without internet), approved or rejected by an organizer. */
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(now()->setTime(10, 0));
    $this->seed(DatabaseSeeder::class);

    $this->organizer = User::where('email', 'organizer@campustrack.test')->first();
    $this->student = User::where('email', 'participant@campustrack.test')->first();
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->student->setProgram($this->program->id);
    $this->activity = makeActivity([
        'title' => 'Orientation', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'abc123',
        'start_date' => now()->addMinutes(5), 'end_date' => now()->addHours(2),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $this->kiosk = Kiosk::create(['organizer_id' => $this->organizer->id]);
    $this->submit = fn (array $data = []) => $this->postJson(KioskLink::submitUrl($this->kiosk, $this->activity), [
        'client_id' => (string) Str::uuid(),
        'id_number' => $this->student->id_number,
        'slot' => $this->activity->days()->first()->slot(),
        'age_seconds' => 0,
        'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
        'agreed' => 1,
        ...$data,
    ]);
});

it('saves attendance by ID number as a request, only by the kiosk signed link, and not as attendance', function () {
    $this->postJson(route('kiosk.submit', $this->activity), [])->assertForbidden();

    ($this->submit)()->assertOk()->assertJson(['success' => true]);

    $request = AttendanceRequest::sole();
    expect($request->status)->toBe('pending')->and($request->mode)->toBe('time-in')->and($request->user_id)->toBe($this->student->id)
        ->and(Attendance::count())->toBe(0);
    Storage::disk('local')->assertExists($request->photoPath());
    // the organizer is told
    expect($this->organizer->notifications()->where('type', 'attendance')->count())->toBe(1);
});

it('refuses a wrong ID number, no photo or agreement, a student it is not for, and a second one', function () {
    ($this->submit)(['id_number' => '0000-00000'])->assertStatus(422);
    ($this->submit)(['id_number' => $this->organizer->id_number])->assertStatus(422);
    ($this->submit)(['face_photo' => null])->assertJsonValidationErrors('face_photo');
    ($this->submit)(['agreed' => 0])->assertJsonValidationErrors('agreed');
    ($this->submit)(['slot' => '2020-01-01'])->assertStatus(422);
    $this->student->setProgram(Program::where('abbreviation', 'BEED')->value('id'));
    ($this->submit)()->assertStatus(422);
    $this->student->setProgram($this->program->id);
    expect(AttendanceRequest::count())->toBe(0);

    // the same one sent again (its answer was lost) is saved once; another one is refused
    $again = ['client_id' => (string) Str::uuid()];
    ($this->submit)($again)->assertOk();
    ($this->submit)($again)->assertOk();
    ($this->submit)()->assertStatus(409);
    expect(AttendanceRequest::count())->toBe(1);
});

it('counts what an offline kiosk sends later at the time it was submitted', function () {
    $submitted = now()->startOfSecond();
    // an hour later Time In is long closed, but it was submitted before the start
    $this->travel(1)->hours();
    ($this->submit)()->assertStatus(422);
    ($this->submit)(['age_seconds' => 3600])->assertOk();

    $request = AttendanceRequest::sole();
    expect($request->submitted_at->timestamp)->toBe($submitted->timestamp);

    $this->actingAs($this->organizer)->postJson(route('attendance-requests.approve', $request))->assertOk();
    $attendance = Attendance::sole();
    expect($attendance->status)->toBe('present')->and($attendance->check_in_time->timestamp)->toBe($submitted->timestamp)
        ->and($attendance->kiosk_id)->toBe($this->kiosk->id)
        ->and($attendance->face_photo)->toBe($request->face_photo)->and($attendance->agreed_at)->not->toBeNull();
});

it('records a Time Out by ID number after the Time In is approved', function () {
    ($this->submit)()->assertOk();
    $this->travel(3)->hours();
    // the Time In still waits for the organizer: its kiosk counts already
    $second = Kiosk::create(['organizer_id' => $this->organizer->id]);
    $this->postJson(KioskLink::submitUrl($second, $this->activity), [
        'client_id' => (string) Str::uuid(), 'id_number' => $this->student->id_number, 'slot' => $this->activity->days()->first()->slot(), 'age_seconds' => 0,
        'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400), 'agreed' => 1,
    ])->assertStatus(422);
    ($this->submit)()->assertOk();
    [$in, $out] = AttendanceRequest::orderBy('id')->get()->all();
    expect($out->mode)->toBe('time-out');

    $this->actingAs($this->organizer);
    $this->postJson(route('attendance-requests.approve', $out))->assertStatus(422);
    expect($out->fresh()->status)->toBe('pending');
    $this->postJson(route('attendance-requests.approve', $in))->assertOk();
    $out->update(['kiosk_id' => $second->id]);
    $this->postJson(route('attendance-requests.approve', $out))->assertStatus(422);
    $out->update(['kiosk_id' => $this->kiosk->id]);
    $this->postJson(route('attendance-requests.approve', $out))->assertOk();
    expect(Attendance::sole()->check_out_time)->not->toBeNull();
    // the student is told of each
    expect($this->student->notifications()->where('type', 'attendance')->pluck('title')->sort()->values()->all())->toBe(['Your Time In was approved', 'Your Time Out was approved']);
    // reviewed once
    $this->postJson(route('attendance-requests.reject', $in), ['reason' => 'Late'])->assertStatus(409);
});

it('lets the organizer reject with a reason, after which the student can send another', function () {
    ($this->submit)()->assertOk();
    $request = AttendanceRequest::sole();

    $this->actingAs($this->organizer);
    $this->postJson(route('attendance-requests.reject', $request), ['reason' => ''])->assertJsonValidationErrors('reason');
    $this->postJson(route('attendance-requests.reject', $request), ['reason' => 'The photo is not of the student.'])->assertOk();
    expect($request->fresh())->status->toBe('rejected')->reason->toBe('The photo is not of the student.')->reviewed_by->toBe($this->organizer->id)
        ->and(Attendance::count())->toBe(0)
        ->and(ActivityLog::where('action', 'attendance-requests.reject')->value('properties')['reason'])->toBe('The photo is not of the student.');
    // the student is told, with the reason
    expect($this->student->notifications()->where('type', 'attendance')->sole())
        ->title->toBe('Your Time In was rejected')->body->toBe('Orientation · Reason: The photo is not of the student.');

    $this->get(route('attendance-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Shared/Attendance/Requests', false)->has('requests', 1)
        ->where('requests.0.id_number', $this->student->id_number)->where('requests.0.reason', 'The photo is not of the student.'));
    $this->get(route('attendance-requests.photo', $request))->assertOk();

    ($this->submit)()->assertOk();
    expect(AttendanceRequest::where('status', 'pending')->count())->toBe(1);
});

it('keeps the requests from students, administrators, and everyone but the one who created the activity', function () {
    ($this->submit)()->assertOk();
    $request = AttendanceRequest::sole();
    $head = User::factory()->programHead()->create(['already_updated_profile' => true, 'already_updated_password' => true]);

    // students and administrators (system administrators) review none
    foreach ([$this->student, User::where('email', 'admin@campustrack.test')->first()] as $user) {
        $this->actingAs($user)->get(route('attendance-requests.index'))->assertForbidden();
        $this->actingAs($user)->postJson(route('attendance-requests.approve', $request))->assertForbidden();
    }
    $this->actingAs($head)->get(route('attendance-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('requests', 0));
    $this->actingAs($head)->postJson(route('attendance-requests.approve', $request))->assertForbidden();
    $this->actingAs($head)->get(route('attendance-requests.photo', $request))->assertForbidden();
    // nor another activity organizer: only the one who created the activity
    $other = User::factory()->organizer()->create(['already_updated_profile' => true, 'already_updated_password' => true]);
    $this->actingAs($other)->get(route('attendance-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('requests', 0));
    $this->actingAs($other)->postJson(route('attendance-requests.approve', $request))->assertForbidden();
});

it('runs each kiosk on one device until an organizer disconnects it', function () {
    $url = KioskLink::url($this->kiosk);
    $cookie = $this->kiosk->cookieName();

    // opening the link takes nothing; starting it does
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('inUse', false));
    $this->post(route('kiosk.start', $this->kiosk))->assertForbidden();
    $token = $this->post(KioskLink::startUrl($this->kiosk))->assertRedirect()->getCookie($cookie)->getValue();
    $this->withCredentials();

    // another device: refused, and it cannot start it either
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('inUse', true));
    $this->post(KioskLink::startUrl($this->kiosk))->assertRedirect()->assertCookieMissing($cookie);
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertStatus(409);

    // both are in the activity log, with the device
    $owner = $this->kiosk->organizer->name;
    expect(ActivityLog::where('category', 'kiosks')->where('subject_id', $this->kiosk->id)->oldest('id')->get(['action', 'description', 'user_agent'])->map->only('action', 'description')->all())->toBe([
        ['action' => 'kiosk.started', 'description' => "Started {$this->kiosk->name} ({$owner}) on a device"],
        ['action' => 'kiosk.refused', 'description' => "A device could not start {$this->kiosk->name} ({$owner}): it is in use on another device"],
    ])->and(ActivityLog::where('action', 'kiosk.started')->value('user_agent'))->not->toBeNull();

    // its own device, also long after (it was offline)
    $this->travel(2)->hours();
    $this->withCookie($cookie, $token);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/Kiosk', false)->where('kiosk', 'Kiosk '.$this->kiosk->kiosk_code));
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertOk();

    // a second kiosk, then the first one disconnected: its device stops, and another one can start it
    $this->actingAs($this->organizer);
    $this->postJson(route('kiosks.store'))->assertCreated()
        ->assertJsonPath('kiosk.name', fn (string $name) => preg_match('/^Kiosk K-[2-9A-HJ-NP-Z]{6}$/', $name) === 1 && $name !== $this->kiosk->name);
    $this->getJson(route('activities.kiosks', $this->activity))->assertJsonPath('kiosks.0.status', 'active')->assertJsonPath('kiosks.1.status', 'free');
    $this->get(route('kiosks.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Kiosks/Index', false)
        // the newest first
        ->where('kiosks.0.status', 'free')->where('kiosks.1.status', 'active')->where('kiosks.0.added_ago', fn (string $ago) => str_ends_with($ago, 'ago'))
        ->where('today', ['Orientation'])->missing('kiosks.1.qr_code'));
    $this->getJson(route('activities.kiosks', $this->activity))->assertJsonMissingPath('kiosks.0.qr_code')->assertJsonMissingPath('kiosks.0.url')->assertJsonPath('slot', $this->activity->placeDay()->slot());
    $this->postJson(route('kiosks.disconnect', $this->kiosk))->assertOk();
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertStatus(409);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('organizer', $this->organizer->name)->where('inUse', false));
    expect($this->kiosk->fresh()->start())->not->toBeNull();
});

it('gives each kiosk its own QR code, and takes the Time Out only at the kiosk of the Time In', function () {
    $second = Kiosk::create(['organizer_id' => $this->organizer->id]);
    $day = $this->activity->days()->first();
    [$one, $two] = [$this->kiosk->codeFor($day), $second->codeFor($day)];
    expect(collect([$one, $two, $day->qr_code])->unique())->toHaveCount(3);

    // the kiosk shows its own
    $this->withCredentials()->withCookie($second->cookieName(), $second->start());
    $this->get(KioskLink::url($second))->assertInertia(fn (Assert $page) => $page->where('activities.0.qr_code', $two)->where('activities.0.schedule.0.qr_code', $two));

    $scan = fn (string $code) => $this->actingAs($this->student)->post(route('activities.attendance.scan', $this->activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);
    $standby = fn () => $this->actingAs($this->student)->getJson(route('student.activities.kiosks', $this->activity))->assertOk();
    $standby()->assertJsonPath('time_out_at', null);
    $scan($one)->assertOk()->assertJsonPath('kiosk', $this->kiosk->kiosk_code);
    $standby()->assertJsonPath('time_out_at', $this->kiosk->kiosk_code);
    $this->travel(3)->hours();
    // not at another kiosk, nor with the day's own code; by ID number neither
    $scan($two)->assertStatus(422)->assertJsonPath('message', "You timed in at kiosk {$this->kiosk->kiosk_code}. Scan the QR code of that same kiosk to Time Out.");
    $scan($day->qr_code)->assertStatus(422);
    $this->postJson(KioskLink::submitUrl($second, $this->activity), [
        'client_id' => (string) Str::uuid(), 'id_number' => $this->student->id_number, 'slot' => $day->slot(), 'age_seconds' => 0,
        'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400), 'agreed' => 1,
    ])->assertStatus(422)->assertJsonPath('message', "You timed in at kiosk {$this->kiosk->kiosk_code}. Time Out at that same kiosk.");
    expect(Attendance::sole()->check_out_time)->toBeNull();
    $scan($this->kiosk->fresh()->codeFor($day))->assertOk();
    $standby()->assertJsonPath('time_out_at', null);

    expect(Attendance::sole())->kiosk_id->toBe($this->kiosk->id);
    // it has attendance: kept
    $this->actingAs($this->organizer)->deleteJson(route('kiosks.destroy', $this->kiosk))->assertStatus(422);
    $this->getJson(route('activities.attendance.updates', $this->activity))->assertJsonPath('attendances.0.kiosk', $this->kiosk->kiosk_code);

    // in the reports, the student's records and the PDFs
    $this->get(route('organizer.reports.attendance'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('attendances', fn ($rows) => collect($rows['data'] ?? $rows)->contains(fn ($row) => $row['kiosk'] === $this->kiosk->kiosk_code)));
    $this->get(route('activities.analytics', $this->activity))->assertInertia(fn (Assert $page) => $page->where('attendances.0.kiosk', $this->kiosk->kiosk_code));
    $this->get(route('students.profile', $this->student))->assertInertia(fn (Assert $page) => $page->where('attendanceLog.0.kiosk', $this->kiosk->kiosk_code));
    queuedReport($this->organizer, route('reports.activities.generate', $this->activity))->assertOk();
});

it('gives the kiosk a new QR code after each submit, without stopping the students who already scanned', function () {
    Event::fake([KioskScanEvent::class]);
    $day = $this->activity->days()->first();
    $this->withCredentials()->withCookie($this->kiosk->cookieName(), $this->kiosk->start());
    $shown = fn () => $this->getJson(KioskLink::feedUrl($this->kiosk))->assertOk()->json('codes')[$this->activity->getRouteKey()][$day->slot()];
    [$second, $third, $fourth] = User::factory()->count(3)->student()->inProgram($this->program)->create(['already_updated_profile' => true, 'already_updated_password' => true])->all();
    $scan = fn (User $student, string $code, bool $check = false) => $this->actingAs($student)->post(route('activities.attendance.scan', $this->activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'preflight' => $check ? 1 : 0, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);

    // the same code until someone submits with it
    $first = $shown();
    expect($shown())->toBe($first);
    $scan($second, $first, true)->assertOk();
    expect($shown())->toBe($first);

    $scan($this->student, $first)->assertOk();
    Event::assertDispatched(KioskScanEvent::class, 1);
    // an offline kiosk has not asked yet: the code on its screen still works for anyone
    $scan($fourth, $first, true)->assertOk();

    $new = $shown();
    expect($new)->not->toBe($first)->and($shown())->toBe($new);

    // the replaced one: a minute later only for those who scanned it in time
    $this->travel(2)->minutes();
    $scan($third, $first, true)->assertStatus(422);
    $scan($second, $first)->assertOk();
    $scan($third, $new)->assertOk();
    expect(Attendance::where('kiosk_id', $this->kiosk->id)->count())->toBe(3);
});

it('lets each organizer and program head manage their own kiosks only', function () {
    $head = User::factory()->programHead()->create(['already_updated_profile' => true, 'already_updated_password' => true]);
    $this->actingAs($this->student)->get(route('kiosks.index'))->assertForbidden();
    $this->actingAs($head);

    // someone else's
    $this->get(route('kiosks.index'))->assertInertia(fn (Assert $page) => $page->has('kiosks', 0)->where('today', []));
    $this->postJson(route('kiosks.disconnect', $this->kiosk))->assertForbidden();
    $this->deleteJson(route('kiosks.destroy', $this->kiosk))->assertForbidden();
    $this->getJson(route('activities.kiosks', $this->activity))->assertForbidden();

    // their own
    $this->postJson(route('kiosks.store'))->assertCreated();
    $own = Kiosk::where('organizer_id', $head->id)->sole();
    $own->start();
    $this->postJson(route('kiosks.disconnect', $own))->assertOk();
    $this->deleteJson(route('kiosks.destroy', $own))->assertOk();
    expect(Kiosk::pluck('id')->all())->toBe([$this->kiosk->id]);
});

it('uses an organizer\'s kiosk at all of their activities, and at no one else\'s', function () {
    $day = ['start_date' => now()->addMinutes(10), 'end_date' => now()->addHours(3), 'status' => 'active', 'program_scope' => 'specific', 'program_ids' => [$this->program->id]];
    $second = makeActivity(['title' => 'Workshop', 'organizer_id' => $this->organizer->id, 'qr_code' => 'workshop', ...$day]);
    $later = makeActivity(['title' => 'Next Month', 'organizer_id' => $this->organizer->id, 'qr_code' => 'later', ...$day, 'start_date' => now()->addMonth(), 'end_date' => now()->addMonth()->addHour(), 'status' => 'pending']);
    $others = makeActivity(['title' => 'Not Theirs', 'organizer_id' => User::where('email', 'admin@campustrack.test')->value('id'), 'qr_code' => 'others', ...$day]);

    // the same kiosk and link: both of today's, not those far ahead or of another organizer
    $this->withCredentials()->withCookie($this->kiosk->cookieName(), $this->kiosk->start());
    $this->get(KioskLink::url($this->kiosk))->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/Kiosk', false)
        ->where('activities', fn ($activities) => collect($activities)->pluck('title')->all() === ['Orientation', 'Workshop']));

    // an activity has its own code at the kiosk, also after the codes were replaced
    $scan = fn ($activity, string $code) => $this->actingAs($this->student)->post(route('activities.attendance.scan', $activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);
    [$one, $two] = [$this->kiosk->codeFor($this->activity->days()->first()), $this->kiosk->codeFor($second->days()->first())];
    $scan($second, $one)->assertStatus(422);
    $scan($this->activity, $one)->assertOk();
    $feed = $this->getJson(KioskLink::feedUrl($this->kiosk))->assertOk()->assertJsonPath('attendances.0.activity_id', $this->activity->getRouteKey());
    expect($feed->json('codes')[$second->getRouteKey()][$second->days()->first()->slot()])->not->toBe($two);
    $scan($second, $one)->assertStatus(422);
    $scan($second, $two)->assertOk();
    expect(Attendance::pluck('kiosk_id')->unique()->all())->toBe([$this->kiosk->id]);

    // and it is not a kiosk of someone else's activity
    $scan($others, $this->kiosk->codeFor($others->days()->first()))->assertStatus(422);
    // on the map only on the days of the activity
    $this->kiosk->fresh()->update(['latitude' => 6.92, 'longitude' => 122.07]);
    $this->actingAs($this->organizer)->getJson(route('activities.kiosks', $second))->assertJsonPath('kiosks.0.location.lat', 6.92);
    $this->getJson(route('activities.kiosks', $later))->assertJsonPath('kiosks.0.location', null);
});

it('finds each student\'s own activity when several are on at the same time, at any kiosk', function () {
    $day = ['organizer_id' => $this->organizer->id, 'start_date' => now()->addMinutes(5), 'end_date' => now()->addHours(2), 'status' => 'active', 'program_scope' => 'specific', 'program_ids' => [$this->program->id]];
    $this->activity->delete();
    $events = collect(['First' => [1], 'Middle' => [2, 3], 'Fourth' => [4]])
        ->map(fn (array $levels, string $title) => makeActivity(['title' => $title, 'year_levels' => $levels, 'qr_code' => $title, ...$day]));
    $student = function (int $level) {
        $user = User::factory()->student()->inProgram($this->program)->create(['already_updated_profile' => true, 'already_updated_password' => true]);
        app(EnrollmentService::class)->enrollCurrent($user, $this->program->id, $level);

        return $user->fresh();
    };
    // every kiosk shows the event of the 1st Year
    $shown = $events['First'];
    $code = fn () => $this->kiosk->fresh()->codeFor($shown->days()->first());
    $scan = fn (User $user, string $code, bool $check = false) => $this->actingAs($user)->post(route('activities.attendance.scan', $shown), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'preflight' => $check ? 1 : 0, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);

    [$first, $third, $fourth] = [$student(1), $student(3), $student(4)];
    $scan($first, $code())->assertOk()->assertJsonPath('activity', 'First');
    $used = $code();
    $scan($third, $used, true)->assertOk()->assertJsonPath('activity.title', 'Middle');
    // the code changed between the check and the photo
    $this->kiosk->fresh()->renewCodes();
    $this->travel(2)->minutes();
    $scan($third, $used)->assertOk()->assertJsonPath('activity', 'Middle')->assertJsonPath('kiosk', $this->kiosk->kiosk_code);
    // opened with the phone's camera
    $this->actingAs($fourth)->get(route('student.activities.show', ['activity' => $shown, 'scan' => 1, 'code' => $code()]))
        ->assertRedirect(route('student.activities.show', ['activity' => $events['Fourth'], 'scan' => 1, 'code' => $this->kiosk->fresh()->codeFor($events['Fourth']->days()->first())]));
    // by ID number
    $this->postJson(KioskLink::submitUrl($this->kiosk, $shown), [
        'client_id' => (string) Str::uuid(), 'id_number' => $fourth->id_number, 'slot' => $shown->days()->first()->slot(), 'age_seconds' => 0,
        'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400), 'agreed' => 1,
    ])->assertOk()->assertJsonPath('message', fn (string $message) => str_contains($message, 'for Fourth'));
    expect(AttendanceRequest::sole()->activity_schedule_id)->toBe($events['Fourth']->id)
        ->and(Attendance::where('user_id', $third->id)->sole()->activity_schedule_id)->toBe($events['Middle']->id);

    // a student of none of them, and the day's own code: as before
    $other = User::factory()->student()->inProgram(Program::where('abbreviation', '!=', 'BSIT')->first())->create(['already_updated_profile' => true, 'already_updated_password' => true]);
    $scan($other, $code())->assertForbidden();
    $scan($fourth, 'First')->assertForbidden();

    // the Time Out too, while the kiosk still shows the 1st Year's
    $this->travel(3)->hours();
    $scan($third, $code())->assertOk()->assertJsonPath('mode', 'time-out')->assertJsonPath('activity', 'Middle');
});

it('takes a day\'s attendance only at the kiosks assigned to it, when there are', function () {
    $second = Kiosk::create(['organizer_id' => $this->organizer->id]);
    $others = Kiosk::create(['organizer_id' => User::where('email', 'admin@campustrack.test')->value('id')]);
    $form = fn (array $kiosks) => [
        'schedule_title' => 'Batch 1', 'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [1], ...campusPin(), 'kiosk_ids' => $kiosks,
        'schedule' => [['date' => today()->format('Y-m-d'), 'start_time' => '10:05', 'end_time' => '12:00']],
    ];
    $update = fn (array $data) => $this->actingAs($this->organizer)->putJson(route('activities.update', $this->activity), $data);

    $this->actingAs($this->organizer)->get(route('activities.edit', $this->activity))
        ->assertInertia(fn (Assert $page) => $page->where('kiosks', [['id' => $this->kiosk->id, 'code' => $this->kiosk->kiosk_code], ['id' => $second->id, 'code' => $second->kiosk_code]])->where('activity.kiosk_ids', []));
    $update($form([$others->id]))->assertJsonValidationErrors('kiosk_ids.0');
    $update($form([$this->kiosk->id]))->assertOk();
    // left out: as they were
    $update(collect($form([]))->except('kiosk_ids')->all())->assertOk();
    $day = $this->activity->fresh()->days()->first();
    expect($day->kiosks->modelKeys())->toBe([$this->kiosk->id]);

    // the other kiosk has another event at the same time
    $workshop = makeActivity(['title' => 'Workshop', 'organizer_id' => $this->organizer->id, 'qr_code' => 'workshop', 'start_date' => now()->addMinutes(5), 'end_date' => now()->addHours(2), 'status' => 'active',
        'program_scope' => 'specific', 'program_ids' => [$this->program->id], 'year_levels' => [2]]);
    $workshop->days()->first()->kiosks()->sync([$second->id]);
    expect($this->kiosk->fresh()->today())->toBe(['Orientation'])->and($second->fresh()->today())->toBe(['Workshop']);

    // a student of the first one there is told where to go; by ID number too
    app(EnrollmentService::class)->enrollCurrent($this->student, $this->program->id, 1);
    $scan = fn ($activity, Kiosk $kiosk) => $this->actingAs($this->student->fresh())->post(route('activities.attendance.scan', $activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $kiosk->fresh()->codeFor($activity->fresh()->days()->first()), 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);
    $told = "This kiosk is not for Orientation. Go to kiosk {$this->kiosk->kiosk_code}.";
    $scan($workshop, $second)->assertStatus(422)->assertJsonPath('message', $told);
    $this->postJson(KioskLink::submitUrl($second, $workshop), [
        'client_id' => (string) Str::uuid(), 'id_number' => $this->student->id_number, 'slot' => $workshop->days()->first()->slot(), 'age_seconds' => 0,
        'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400), 'agreed' => 1,
    ])->assertStatus(422)->assertJsonPath('message', $told);
    $scan($this->activity, $second)->assertStatus(422);
    $scan($this->activity, $this->kiosk)->assertOk()->assertJsonPath('kiosk', $this->kiosk->kiosk_code);

    // none: all of them again
    $update([...$form([]), 'kiosk_ids' => null])->assertOk();
    expect($this->activity->fresh()->days()->first()->kiosks)->toBeEmpty();
});

it('keeps where a running kiosk is, for the organizers and the students it is open to', function () {
    $url = KioskLink::locationUrl($this->kiosk);
    $place = ['latitude' => 6.9215, 'longitude' => 122.0791, 'accuracy' => 12.5];
    $staff = route('activities.kiosks', $this->activity);
    $student = route('student.activities.kiosks', $this->activity);

    // each kiosk of an activity has its own pin color
    expect($this->kiosk->color)->toBe(Kiosk::COLORS[0])->and(Kiosk::create(['organizer_id' => $this->organizer->id])->color)->toBe(Kiosk::COLORS[1]);
    Kiosk::latest('id')->first()->delete();

    // only the device it runs on, by the signed link
    $this->postJson(route('kiosk.location', $this->kiosk), $place)->assertForbidden();
    $this->postJson($url, $place)->assertStatus(409);
    $this->withCredentials()->withCookie($this->kiosk->cookieName(), $this->kiosk->start());
    $this->postJson($url, ['latitude' => 100, 'longitude' => 1])->assertStatus(422);
    $this->postJson($url, $place)->assertOk();

    $this->actingAs($this->organizer)->getJson($staff)->assertJsonPath('kiosks.0.location.lat', 6.9215)->assertJsonPath('kiosks.0.location.accuracy', 12.5);
    // the students: its code and place only
    $this->actingAs($this->student)->getJson($student)->assertOk()->assertJsonCount(1, 'kiosks')
        ->assertJsonPath('kiosks.0.color', Kiosk::COLORS[0])
        ->assertJsonPath('kiosks.0.code', $this->kiosk->kiosk_code)->assertJsonPath('kiosks.0.location.lng', 122.0791)
        ->assertJsonMissingPath('kiosks.0.url')->assertJsonMissingPath('kiosks.0.qr_code');

    // one that is not running is not on their map; disconnected, its place is gone
    $this->kiosk->fresh()->update(['last_seen_at' => now()->subMinutes(10)]);
    $this->getJson($student)->assertJsonCount(0, 'kiosks');
    $this->kiosk->fresh()->disconnect();
    $this->actingAs($this->organizer)->getJson($staff)->assertJsonPath('kiosks.0.location', null);
});

it('opens the administrators\' kiosks to the activity organizers, and theirs to the administrators', function () {
    $admin = User::where('email', 'admin@campustrack.test')->firstOrFail();
    $theirs = Kiosk::create(['organizer_id' => $admin->id]);
    $other = User::whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))->firstOrFail();
    $programHeads = Kiosk::create(['organizer_id' => $other->id]);
    $theirs->start();

    $this->actingAs($this->organizer)->get(route('kiosks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('kiosks', 2)->where('kiosks.0.id', $theirs->id)->where('kiosks.0.own', false)->where('kiosks.0.handled_by', $admin->name)->where('kiosks.0.handled_by_role', 'Administrator')->where('kiosks.1.handled_by', 'You')->where('kiosks.1.own', true)
        ->where('kiosks.0.url', KioskLink::url($theirs)));
    $this->postJson(route('kiosks.disconnect', $theirs))->assertOk();
    $this->deleteJson(route('kiosks.destroy', $theirs))->assertForbidden();
    $this->postJson(route('kiosks.disconnect', $programHeads))->assertForbidden();

    // and the administrators see the activity organizers' and the program heads' kiosks, without deleting them
    $organizers = Kiosk::where('organizer_id', $this->organizer->id)->firstOrFail();
    $this->actingAs($admin)->get(route('kiosks.index'))->assertInertia(fn (Assert $page) => $page
        ->has('kiosks', 3)->where('kiosks.0.id', $programHeads->id)->where('kiosks.0.handled_by', $other->name)->where('kiosks.0.handled_by_role', 'Program Head')
        ->where('kiosks.1.id', $theirs->id)->where('kiosks.1.own', true)->where('kiosks.2.id', $organizers->id)->where('kiosks.2.own', false)->where('kiosks.2.handled_by', $this->organizer->name)->where('kiosks.2.handled_by_role', 'Activity Organizer'));
    $this->postJson(route('kiosks.disconnect', $organizers))->assertOk();
    $this->deleteJson(route('kiosks.destroy', $organizers))->assertForbidden();
    $this->postJson(route('kiosks.disconnect', $programHeads))->assertOk();
    $this->deleteJson(route('kiosks.destroy', $programHeads))->assertForbidden();

    // read only: no adding, deleting (not even their own) or link
    $this->get(route('kiosks.index'))->assertInertia(fn (Assert $page) => $page->where('kiosks.0.url', null)->where('kiosks.1.url', null));
    $this->postJson(route('kiosks.store'))->assertForbidden();
    $theirs->disconnect();
    $this->deleteJson(route('kiosks.destroy', $theirs))->assertForbidden();
    expect(Kiosk::where('organizer_id', $admin->id)->count())->toBe(1);

    // a program head sees their own only
    $this->actingAs($other)->get(route('kiosks.index'))->assertInertia(fn (Assert $page) => $page->has('kiosks', 1)->where('kiosks.0.id', $programHeads->id));
});

it('shows a kiosk\'s attendance log, by activity', function () {
    $older = makeActivity(['title' => 'Assembly', 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'start_date' => now()->subDays(3), 'end_date' => now()->subDays(3)->addHours(2)]);
    Attendance::create(['activity_schedule_id' => $older->id, 'user_id' => $this->student->id, 'attendance_date' => now()->subDays(3)->toDateString(), 'check_in_time' => now()->subDays(3), 'status' => 'present', 'kiosk_id' => $this->kiosk->id]);
    $log = fn (array $query = []) => $this->getJson(route('kiosks.attendance', [$this->kiosk, ...$query]));

    // today's first, then the one chosen in the dropdown
    $this->actingAs($this->organizer);
    $log()->assertOk()->assertJsonPath('activity', $this->activity->getRouteKey())->assertJsonCount(2, 'activities')->assertJsonPath('activities.1.title', 'Assembly')->assertJsonCount(0, 'logs');
    $log(['activity' => $older->getRouteKey()])->assertJsonPath('activity', $older->getRouteKey())->assertJsonPath('logs.0.name', $this->student->name)->assertJsonPath('logs.0.kiosk', $this->kiosk->kiosk_code);

    // administrators see no attendance; others' kiosks neither
    $this->actingAs(User::where('email', 'admin@campustrack.test')->firstOrFail());
    $log()->assertForbidden();
    $this->actingAs(User::whereHas('roles', fn ($roles) => $roles->where('name', 'Program Head'))->firstOrFail());
    $log()->assertForbidden();
});
