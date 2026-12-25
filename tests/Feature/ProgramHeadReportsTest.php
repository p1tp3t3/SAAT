<?php

use App\Models\ActivitySchedule;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StudentSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A program head's Reports - Summary, Attendance and Activities (App\Support\ReportScope): the activities they created,
 * and their programs' students only.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed([DatabaseSeeder::class, StudentSeeder::class]);
    Storage::fake('local');
    $this->travelTo('2026-12-08 09:00');

    $this->organizer = User::where('email', 'organizer@campustrack.test')->firstOrFail();
    $this->bsn = Program::where('abbreviation', 'BSN')->firstOrFail();
    $this->head = User::where('email', 'programhead.bsn@campustrack.test')->firstOrFail();
    $this->head->forceFill(['already_updated_profile' => true, 'already_updated_password' => true])->save();
    $this->create = fn (User $user, string $title, string $date) => $this->actingAs($user)->post(route('activities.store'), [
        'title' => $title,
        'schedule' => [['date' => $date, 'start_time' => '09:00', 'end_time' => '11:00']],
        ...campusPin(),
        'program_scope' => 'specific',
        'program_ids' => [$this->bsn->id],
    ])->assertSessionHasNoErrors();
});

it('gives a program head the Summary, Attendance and Activities reports of their own activities and programs', function () {
    ($this->create)($this->head, 'BSN Seminar', '2026-12-15');
    ($this->create)($this->organizer, 'Organizer Assembly', '2026-12-16');
    $theirs = ActivitySchedule::whereRelation('series', 'title', 'BSN Seminar')->firstOrFail();

    $this->actingAs($this->head)->get(route('program-head.reports.activities'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Activities', false)
            ->where('activities', fn ($activities) => collect($activities)->pluck('id')->all() === [$theirs->getRouteKey()])
            // their own programs to pick from
            ->where('programs', fn ($programs) => collect($programs)->pluck('abbreviation')->all() === ['BSN'])
            ->where('isAdmin', false));

    $this->actingAs($this->head)->get(route('program-head.reports.attendance'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Attendance', false)
            ->where('activities', fn ($activities) => collect($activities)->pluck('title')->all() === ['BSN Seminar']));

    $this->actingAs($this->head)->get(route('program-head.reports.summary'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Shared/Reports/Summary', false)->where('totals.activities', 1));

    // another program picked: not theirs, so not kept
    $bsit = Program::where('abbreviation', 'BSIT')->firstOrFail();
    $this->actingAs($this->head)->get(route('program-head.reports.summary', ['program_id' => $bsit->id]))
        ->assertInertia(fn (Assert $page) => $page->where('filters', []));

    // the organizer's reports are not theirs, and theirs are not the organizer's
    $this->actingAs($this->organizer)->get(route('program-head.reports.summary'))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('organizer.reports.activities'))
        ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($activities) => collect($activities)->doesntContain(fn ($activity) => $activity['title'] === 'BSN Seminar')));
});
