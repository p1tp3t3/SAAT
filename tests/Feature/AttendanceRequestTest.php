<?php

use App\Events\KioskScanEvent;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Kiosk;
use App\Models\Program;
use App\Models\User;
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
    $this->participant = User::where('email', 'participant@campustrack.test')->first();
    $this->program = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->participant->setProgram($this->program->id);
    $this->activity = makeActivity([
        'title' => 'Orientation', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'abc123',
        'start_date' => now()->addMinutes(5), 'end_date' => now()->addHours(2),
        'program_scope' => 'specific', 'program_ids' => [$this->program->id],
    ]);
    $this->kiosk = $this->activity->kiosks()->create();
    $this->submit = fn (array $data = []) => $this->postJson(KioskLink::submitUrl($this->kiosk), [
        'client_id' => (string) Str::uuid(),
        'id_number' => $this->participant->id_number,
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
    expect($request->status)->toBe('pending')->and($request->mode)->toBe('time-in')->and($request->user_id)->toBe($this->participant->id)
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
    $this->participant->setProgram(Program::where('abbreviation', 'BEED')->value('id'));
    ($this->submit)()->assertStatus(422);
    $this->participant->setProgram($this->program->id);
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

    $this->actingAs($this->organizer)->postJson(route('admin.attendance-requests.approve', $request))->assertOk();
    $attendance = Attendance::sole();
    expect($attendance->status)->toBe('present')->and($attendance->check_in_time->timestamp)->toBe($submitted->timestamp)
        ->and($attendance->kiosk_id)->toBe($this->kiosk->id)->and($attendance->kiosk_out_id)->toBeNull()
        ->and($attendance->face_photo)->toBe($request->face_photo)->and($attendance->agreed_at)->not->toBeNull();
});

it('records a Time Out by ID number after the Time In is approved', function () {
    ($this->submit)()->assertOk();
    $this->travel(3)->hours();
    ($this->submit)()->assertOk();
    [$in, $out] = AttendanceRequest::orderBy('id')->get()->all();
    expect($out->mode)->toBe('time-out');

    $this->actingAs($this->organizer);
    $this->postJson(route('admin.attendance-requests.approve', $out))->assertStatus(422);
    expect($out->fresh()->status)->toBe('pending');
    $this->postJson(route('admin.attendance-requests.approve', $in))->assertOk();
    $this->postJson(route('admin.attendance-requests.approve', $out))->assertOk();
    expect(Attendance::sole()->check_out_time)->not->toBeNull();
    // reviewed once
    $this->postJson(route('admin.attendance-requests.reject', $in), ['reason' => 'Late'])->assertStatus(409);
});

it('lets the organizer reject with a reason, after which the student can send another', function () {
    ($this->submit)()->assertOk();
    $request = AttendanceRequest::sole();

    $this->actingAs($this->organizer);
    $this->postJson(route('admin.attendance-requests.reject', $request), ['reason' => ''])->assertJsonValidationErrors('reason');
    $this->postJson(route('admin.attendance-requests.reject', $request), ['reason' => 'The photo is not of the student.'])->assertOk();
    expect($request->fresh())->status->toBe('rejected')->reason->toBe('The photo is not of the student.')->reviewed_by->toBe($this->organizer->id)
        ->and(Attendance::count())->toBe(0)
        ->and(ActivityLog::where('action', 'admin.attendance-requests.reject')->value('properties')['reason'])->toBe('The photo is not of the student.');

    $this->get(route('admin.attendance-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Shared/Attendance/Requests', false)->has('requests', 1)
        ->where('requests.0.id_number', $this->participant->id_number)->where('requests.0.reason', 'The photo is not of the student.'));
    $this->get(route('admin.attendance-requests.photo', $request))->assertOk();

    ($this->submit)()->assertOk();
    expect(AttendanceRequest::where('status', 'pending')->count())->toBe(1);
});

it('keeps the requests from students, administrators and the program heads of other activities', function () {
    ($this->submit)()->assertOk();
    $request = AttendanceRequest::sole();
    $head = User::factory()->programHead()->create(['already_updated_profile' => true, 'already_updated_password' => true]);

    foreach ([$this->participant, User::where('email', 'admin@campustrack.test')->first()] as $user) {
        $this->actingAs($user)->get(route('admin.attendance-requests.index'))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.attendance-requests.approve', $request))->assertForbidden();
    }
    $this->actingAs($head)->get(route('admin.attendance-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('requests', 0));
    $this->actingAs($head)->postJson(route('admin.attendance-requests.approve', $request))->assertForbidden();
    $this->actingAs($head)->get(route('admin.attendance-requests.photo', $request))->assertForbidden();
});

it('runs each kiosk on one device until an organizer disconnects it', function () {
    $url = KioskLink::url($this->kiosk);
    $cookie = $this->kiosk->cookieName();

    // opening the link takes nothing; starting it does
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('inUse', false));
    $this->post(route('kiosk.start', [$this->activity, $this->kiosk]))->assertForbidden();
    $token = $this->post(KioskLink::startUrl($this->kiosk))->assertRedirect()->getCookie($cookie)->getValue();
    $this->withCredentials();

    // another device: refused, and it cannot start it either
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('inUse', true));
    $this->post(KioskLink::startUrl($this->kiosk))->assertRedirect()->assertCookieMissing($cookie);
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertStatus(409);

    // its own device, also long after (it was offline)
    $this->travel(2)->hours();
    $this->withCookie($cookie, $token);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/Kiosk', false)->where('kiosk', 'Kiosk '.$this->kiosk->kiosk_code));
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertOk();

    // a second kiosk, then the first one disconnected: its device stops, and another one can start it
    $this->actingAs($this->organizer);
    $this->postJson(route('admin.activities.kiosks.store', $this->activity))->assertCreated()
        ->assertJsonPath('kiosk.name', fn (string $name) => preg_match('/^Kiosk K-[2-9A-HJ-NP-Z]{6}$/', $name) === 1 && $name !== $this->kiosk->name);
    $this->getJson(route('admin.activities.kiosks.index', $this->activity))->assertJsonPath('kiosks.0.status', 'free')->assertJsonPath('kiosks.1.status', 'active')->assertJsonPath('kiosks.0.added_ago', fn (string $ago) => str_ends_with($ago, 'ago'));
    $this->getJson(route('admin.activities.kiosks.index', $this->activity))->assertJsonMissingPath('kiosks.1.qr_code')->assertJsonPath('slot', $this->activity->placeDay()->slot());
    $this->postJson(route('admin.activities.kiosks.disconnect', [$this->activity, $this->kiosk]))->assertOk();
    $this->getJson(KioskLink::feedUrl($this->kiosk))->assertStatus(409);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shared/Attendance/KioskStart', false)->where('closed', false)->where('inUse', false));
    expect($this->kiosk->fresh()->start())->not->toBeNull();
});

it('gives each kiosk its own QR code, and records which one was scanned at Time In and Time Out', function () {
    $second = $this->activity->kiosks()->create();
    $day = $this->activity->days()->first();
    [$one, $two] = [$this->kiosk->codeFor($day), $second->codeFor($day)];
    expect(collect([$one, $two, $day->qr_code])->unique())->toHaveCount(3);

    // the kiosk shows its own
    $this->withCredentials()->withCookie($second->cookieName(), $second->start());
    $this->get(KioskLink::url($second))->assertInertia(fn (Assert $page) => $page->where('activity.qr_code', $two)->where('activity.schedule.0.qr_code', $two));

    $scan = fn (string $code) => $this->actingAs($this->participant)->post(route('activities.attendance.scan', $this->activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);
    $scan($one)->assertOk();
    $this->travel(3)->hours();
    // (the first one's code was used, the second one's was not)
    $scan($two)->assertOk();

    expect(Attendance::sole())->kiosk_id->toBe($this->kiosk->id)->kiosk_out_id->toBe($second->id);
    // it has attendance: kept
    $this->actingAs($this->organizer)->deleteJson(route('admin.activities.kiosks.destroy', [$this->activity, $second]))->assertStatus(422);
    $this->getJson(route('admin.activities.attendance.updates', $this->activity))->assertJsonPath('attendances.0.kiosk', $this->kiosk->kiosk_code)->assertJsonPath('attendances.0.kiosk_out', $second->kiosk_code);
    expect(Attendance::sole()->kioskLabel())->toBe("In: {$this->kiosk->kiosk_code} · Out: {$second->kiosk_code}");

    // in the reports, the student's records and the PDFs
    $this->get(route('admin.reports.attendance'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('attendances', fn ($rows) => collect($rows['data'] ?? $rows)->contains(fn ($row) => $row['kiosk'] === $this->kiosk->kiosk_code && $row['kiosk_out'] === $second->kiosk_code)));
    $this->get(route('admin.activities.analytics', $this->activity))->assertInertia(fn (Assert $page) => $page->where('attendances.0.kiosk_out', $second->kiosk_code));
    $this->get(route('students.profile', $this->participant))->assertInertia(fn (Assert $page) => $page->where('attendanceLog.0.kiosk', $this->kiosk->kiosk_code));
    $this->get(route('reports.activity.pdf', $this->activity))->assertOk();
});

it('gives the kiosk a new QR code after each submit, without stopping the students who already scanned', function () {
    Event::fake([KioskScanEvent::class]);
    $day = $this->activity->days()->first();
    $this->withCredentials()->withCookie($this->kiosk->cookieName(), $this->kiosk->start());
    $shown = fn () => $this->getJson(KioskLink::feedUrl($this->kiosk))->assertOk()->json('codes')[$day->slot()];
    [$second, $third, $fourth] = User::factory()->count(3)->participant()->inProgram($this->program)->create(['already_updated_profile' => true, 'already_updated_password' => true])->all();
    $scan = fn (User $student, string $code, bool $check = false) => $this->actingAs($student)->post(route('activities.attendance.scan', $this->activity), [
        ...atCampus(), 'source' => 'qr', 'qr_code' => $code, 'preflight' => $check ? 1 : 0, 'agreed' => 1, 'face_photo' => UploadedFile::fake()->image('attendance.jpg', 300, 400),
    ], ['Accept' => 'application/json']);

    // the same code until someone submits with it
    $first = $shown();
    expect($shown())->toBe($first);
    $scan($second, $first, true)->assertOk();
    expect($shown())->toBe($first);

    $scan($this->participant, $first)->assertOk();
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

it('lets a program head run the kiosks of their own activities, and only those', function () {
    $head = User::factory()->programHead()->create(['already_updated_profile' => true, 'already_updated_password' => true]);
    $this->actingAs($head);

    // someone else's activity
    $this->getJson(route('admin.activities.kiosks.index', $this->activity))->assertForbidden();
    $this->postJson(route('admin.activities.kiosks.store', $this->activity))->assertForbidden();
    $this->postJson(route('admin.activities.kiosks.disconnect', [$this->activity, $this->kiosk]))->assertForbidden();
    $this->deleteJson(route('admin.activities.kiosks.destroy', [$this->activity, $this->kiosk]))->assertForbidden();

    // their own
    $this->activity->series->update(['organizer_id' => $head->id]);
    $this->get(route('admin.activities.show', $this->activity))->assertOk();
    $this->postJson(route('admin.activities.kiosks.store', $this->activity))->assertCreated();
    $this->getJson(route('admin.activities.kiosks.index', $this->activity))->assertOk()->assertJsonCount(2, 'kiosks');
    $this->kiosk->start();
    $this->postJson(route('admin.activities.kiosks.disconnect', [$this->activity, $this->kiosk]))->assertOk();
    $this->deleteJson(route('admin.activities.kiosks.destroy', [$this->activity, $this->kiosk]))->assertOk();
    expect($this->activity->kiosks()->count())->toBe(1);
});

it('keeps where a running kiosk is, for the organizers and the students it is open to', function () {
    $url = KioskLink::locationUrl($this->kiosk);
    $place = ['latitude' => 6.9215, 'longitude' => 122.0791, 'accuracy' => 12.5];
    $staff = route('admin.activities.kiosks.index', $this->activity);
    $student = route('participant.activities.kiosks', $this->activity);

    // each kiosk of an activity has its own pin color
    expect($this->kiosk->color)->toBe(Kiosk::COLORS[0])->and($this->activity->kiosks()->create()->color)->toBe(Kiosk::COLORS[1]);
    $this->activity->kiosks()->reorder('id', 'desc')->first()->delete();

    // only the device it runs on, by the signed link
    $this->postJson(route('kiosk.location', [$this->activity, $this->kiosk]), $place)->assertForbidden();
    $this->postJson($url, $place)->assertStatus(409);
    $this->withCredentials()->withCookie($this->kiosk->cookieName(), $this->kiosk->start());
    $this->postJson($url, ['latitude' => 100, 'longitude' => 1])->assertStatus(422);
    $this->postJson($url, $place)->assertOk();

    $this->actingAs($this->organizer)->getJson($staff)->assertJsonPath('kiosks.0.location.lat', 6.9215)->assertJsonPath('kiosks.0.location.accuracy', 12.5);
    // the students: its code and place only
    $this->actingAs($this->participant)->getJson($student)->assertOk()->assertJsonCount(1, 'kiosks')
        ->assertJsonPath('kiosks.0.color', Kiosk::COLORS[0])
        ->assertJsonPath('kiosks.0.code', $this->kiosk->kiosk_code)->assertJsonPath('kiosks.0.location.lng', 122.0791)
        ->assertJsonMissingPath('kiosks.0.url')->assertJsonMissingPath('kiosks.0.qr_code');

    // one that is not running is not on their map; disconnected, its place is gone
    $this->kiosk->fresh()->update(['last_seen_at' => now()->subMinutes(10)]);
    $this->getJson($student)->assertJsonCount(0, 'kiosks');
    $this->kiosk->fresh()->disconnect();
    $this->actingAs($this->organizer)->getJson($staff)->assertJsonPath('kiosks.0.location', null);
});
