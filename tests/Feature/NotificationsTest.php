<?php

use App\Models\ActivitySchedule;
use App\Models\Notification;
use App\Models\Program;
use App\Models\User;
use App\Support\Notifications;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StudentSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * The notifications sent when an activity is changed or cancelled, the attendance alerts to program heads, and the
 * clean-up of old notifications (App\Support\Notifications).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed([DatabaseSeeder::class, StudentSeeder::class]);
    Storage::fake('local');
    $this->travelTo('2026-12-08 09:00');

    $this->organizer = User::where('email', 'organizer@campustrack.test')->firstOrFail();
    $this->bsn = Program::where('abbreviation', 'BSN')->firstOrFail();
    $this->head = User::where('email', 'programhead.bsn@campustrack.test')->firstOrFail();
    $this->payload = fn (array $days) => [
        'title' => 'BSN Assembly',
        'schedule' => $days,
        ...campusPin(),
        'program_scope' => 'specific',
        'program_ids' => [$this->bsn->id],
    ];
    $this->actingAs($this->organizer)->post(route('activities.store'), ($this->payload)([['date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '11:00']]))->assertSessionHasNoErrors();
    $this->activity = ActivitySchedule::whereRelation('series', 'title', 'BSN Assembly')->firstOrFail();
    $this->bsnStudent = User::query()->withRole('Student')->whereHas('latestEnrollment', fn ($link) => $link->where('program_id', $this->bsn->id))->firstOrFail();
    $this->otherStudent = User::query()->withRole('Student')->whereHas('latestEnrollment', fn ($link) => $link->where('program_id', '!=', $this->bsn->id))->firstOrFail();
});

it('tells the students and program heads when an activity still to come is changed or cancelled', function () {
    // only its title changed: nobody is told
    $this->actingAs($this->organizer)->put(route('activities.update', $this->activity), [...($this->payload)([['date' => '2026-12-15', 'start_time' => '09:00', 'end_time' => '11:00']]), 'title' => 'BSN General Assembly'])
        ->assertSessionHasNoErrors();
    expect(Notification::where('type', 'activity')->count())->toBe(0);

    // a new time: its students and BSN's head are told, not other students
    $this->actingAs($this->organizer)->put(route('activities.update', $this->activity), ($this->payload)([['date' => '2026-12-15', 'start_time' => '13:00', 'end_time' => '15:00']]))
        ->assertSessionHasNoErrors();
    expect($this->bsnStudent->notifications()->where('type', 'activity')->sole())->title->toBe('BSN Assembly was changed')->body->toStartWith('Now Dec 15, 1:00 PM')
        ->and($this->head->notifications()->where('type', 'activity')->count())->toBe(1)
        ->and($this->otherStudent->notifications()->where('type', 'activity')->count())->toBe(0);

    // cancelled
    $this->actingAs($this->organizer)->post(route('activities.cancel', $this->activity))->assertRedirect();
    expect($this->bsnStudent->notifications()->where('type', 'activity')->latest('id')->first()->title)->toBe('BSN Assembly was cancelled');
});

it('alerts program heads once when a student falls below the threshold, and deletes old notifications', function () {
    // three BSN seminars that nobody came to: BSN's students are below the threshold
    foreach (range(3, 1) as $daysAgo) {
        makeActivity([
            'title' => "Seminar {$daysAgo}", 'organizer_id' => $this->organizer->id, 'status' => 'completed', 'qr_code' => "bsn-seminar-{$daysAgo}",
            'start_date' => now()->subDays($daysAgo), 'end_date' => now()->subDays($daysAgo)->addHours(2),
            'program_scope' => 'specific', 'program_ids' => [$this->bsn->id],
        ]);
    }

    expect(Notifications::attendanceAlerts())->toBeGreaterThan(0);
    $alert = $this->head->notifications()->where('type', 'alert')->where('title', 'like', $this->bsnStudent->name.'%')->sole();
    expect($alert->title)->toBe("{$this->bsnStudent->name} is below 75% attendance")->and($alert->body)->toStartWith('Rolling average 0%');
    $alerts = $this->head->notifications()->where('type', 'alert')->count();
    // again: the same students are not alerted of twice
    expect(Notifications::attendanceAlerts())->toBe(0)
        ->and($this->head->notifications()->where('type', 'alert')->count())->toBe($alerts)
        // (a student of another program: not to BSN's head)
        ->and($this->head->notifications()->where('type', 'alert')->where('title', 'like', $this->otherStudent->name.'%')->exists())->toBeFalse();

    // old ones: read after 60 days, any after 180
    $old = fn (int $days, bool $read) => Notification::create(['user_id' => $this->head->id, 'type' => 'upcoming', 'title' => "{$days} days", 'read_at' => $read ? now() : null])
        ->forceFill(['created_at' => now()->subDays($days)])->save();
    $old(61, true);
    $old(61, false);
    $old(181, false);
    $old(10, true);
    Notifications::prune();
    expect($this->head->notifications()->where('type', 'upcoming')->pluck('title')->sort()->values()->all())->toBe(['10 days', '61 days']);
});
