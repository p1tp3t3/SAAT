<?php

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\User;
use App\Support\ActivityFiles;
use Database\Seeders\ActivityPictureSeeder;
use Database\Seeders\ActivitySeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The activities' activity numbers (ACT-2026-1208-01), the folder of each activity named after it, and in it those of its schedules.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    $this->travelTo('2026-12-08 09:00');

    $this->organizer = User::where('email', 'organizer@campustrack.test')->firstOrFail();
    $this->student = User::where('email', 'participant@campustrack.test')->firstOrFail();
});

it('numbers the activities by the date they are created and their order that day', function () {
    $create = function (string $title) {
        $this->actingAs($this->organizer)->post(route('activities.store'), [
            'title' => $title, 'schedule' => [['date' => now()->addDays(ActivitySchedule::count() + 3)->format('Y-m-d'), 'start_time' => '09:00', 'end_time' => '11:00']], ...campusPin(),
        ])->assertSessionHasNoErrors();

        return ActivitySchedule::whereRelation('series', 'title', $title)->firstOrFail();
    };

    $first = $create('One');
    expect($first->activity_number)->toBe('ACT-2026-1208-01')->and($create('Two')->activity_number)->toBe('ACT-2026-1208-02');

    // past 99 it goes on, and the next day starts again
    Activity::query()->where('title', 'Two')->toBase()->update(['activity_number' => 'ACT-2026-1208-99']);
    expect($create('Three')->activity_number)->toBe('ACT-2026-1208-100')->and($create('Four')->activity_number)->toBe('ACT-2026-1208-101');
    $this->travelTo('2026-12-09 09:00');
    expect($create('Five')->activity_number)->toBe('ACT-2026-1209-01');

    // it stays the same when the activity is changed
    $first->series->update(['title' => 'One changed', 'activity_number' => 'ACT-1']);
    expect($first->fresh()->activity_number)->toBe('ACT-2026-1208-01');

    $this->actingAs($this->organizer)->get(route('activities.index'))
        ->assertInertia(fn (Assert $page) => $page->where('series', fn ($rows) => collect($rows)->pluck('activity_number')->contains('ACT-2026-1209-01')));
});

it('keeps the files of an activity in one folder named after its activity number and title', function () {
    $activity = makeActivity(['title' => 'Sports: Day 1/2?', 'organizer_id' => $this->organizer->id, 'status' => 'active', 'qr_code' => 'sports', 'start_date' => now(), 'end_date' => now()->addHour()]);
    $folder = 'activities/'.$activity->activity_number.'-Sports Day 1 2/2026-12-08-01';
    $scan = fn () => $this->actingAs($this->student)->post(route('activities.attendance.scan', $activity), [
        'source' => 'qr', 'qr_code' => 'sports', ...atCampus(), 'agreed' => '1', 'face_photo' => UploadedFile::fake()->image('face.jpg'),
    ], ['Accept' => 'application/json'])->assertOk();
    $record = fn () => Attendance::forActivity($activity->id)->firstOrFail();

    // both folders are there from the start
    expect(Storage::disk('local')->directories($folder))->toEqualCanonicalizing([$folder.'/attendance-logs', $folder.'/pics']);

    $scan();
    Storage::disk('local')->assertExists($folder.'/attendance-logs/'.$record()->face_photo);

    // a new title renames the folder; the Time Out photo goes in the same one
    $activity->update(['title' => 'Sports Fest']);
    $renamed = 'activities/'.$activity->activity_number.'-Sports Fest/2026-12-08-01';
    $this->travelTo(now()->addMinutes(61));
    $scan();
    expect(Storage::disk('local')->directories('activities'))->toBe([dirname($renamed)])
        ->and(Storage::disk('local')->files($renamed.'/attendance-logs'))->toHaveCount(2)
        ->and($record()->photoPath())->toBe($renamed.'/attendance-logs/'.$record()->face_photo);
    foreach (['in', 'out'] as $type) {
        $this->actingAs($this->organizer)->get(route('activities.attendance.photo', [$activity, $record()->id, $type]))->assertOk();
    }

    // only the capitals changed
    $activity->update(['title' => 'SPORTS Fest']);
    expect(Storage::disk('local')->directories('activities'))->toBe(['activities/'.$activity->activity_number.'-SPORTS Fest']);
});

it('moves the files saved in the earlier places into the folders, and finds them until then', function () {
    $disk = Storage::disk('local');
    $make = fn (string $title) => makeActivity(['title' => $title, 'organizer_id' => $this->organizer->id, 'start_date' => now()]);
    [$one, $two] = [$make('One'), $make('Two')];
    $folder = fn (ActivitySchedule $activity) => "activities/{$activity->activity_number}-{$activity->title}/{$activity->schedule_no}";
    $attend = fn (ActivitySchedule $activity, array $photos) => Attendance::create(['activity_schedule_id' => $activity->id, 'user_id' => $this->student->id, 'check_in_time' => now(), 'status' => 'present', ...$photos]);

    // directly in attendance-photos, in an activity's folder there, a poster in activities/{id}, and one directly in the
    // activity's folder (before it had schedules)
    $old = ['attendance-photos/shared.jpg', "attendance-photos/{$two->activity_number}-Two/out.jpg", "activities/{$one->id}/poster.jpg", "activities/{$two->activity_number}-Two/pics/two.jpg"];
    foreach ([...$old, 'attendance-photos/unused.jpg'] as $path) {
        $disk->put($path, $path);
    }
    $one->update(['poster' => 'poster.jpg']);
    $two->update(['poster' => 'two.jpg']);
    $first = $attend($one, ['face_photo' => 'shared.jpg']);
    $second = $attend($two, ['face_photo' => 'shared.jpg', 'face_photo_out' => 'out.jpg', 'check_out_time' => now()]);
    expect([$first->photoPath(), $second->photoPath('out'), $one->imagePath('poster.jpg'), $two->imagePath('two.jpg')])->toBe($old);

    expect(ActivityFiles::organize())->toBe(4)->and(ActivityFiles::organize())->toBe(0);
    // one no record uses is left where it is
    expect($disk->allFiles())->toEqualCanonicalizing([
        $folder($one).'/pics/poster.jpg',
        $folder($one).'/attendance-logs/shared.jpg',
        $folder($two).'/attendance-logs/shared.jpg',
        $folder($two).'/attendance-logs/out.jpg',
        $folder($two).'/pics/two.jpg',
        'attendance-photos/unused.jpg',
    ]);
    expect($disk->get($one->imagePath('poster.jpg')))->toBe($old[2])
        ->and($disk->get($second->photoPath()))->toBe($old[0])
        ->and($disk->get($second->photoPath('out')))->toBe($old[1])
        ->and($disk->directories('activities'))->toHaveCount(2);

    // the old folder goes once it is empty
    $disk->delete('attendance-photos/unused.jpg');
    ActivityFiles::organize();
    expect($disk->directories())->toBe(['activities']);
});

it('gives the test activities a poster and venue photos, and keeps the pictures they have', function () {
    $disk = Storage::disk('local');
    $this->seed(ActivitySeeder::class);
    $activity = ActivitySchedule::whereRelation('series', 'title', 'Intramurals')->firstOrFail();
    $folder = "activities/{$activity->activity_number}-Intramurals/{$activity->schedule_no}/pics";
    // three places
    expect($disk->files($folder))->toHaveCount(4)->and($activity->poster)->toBe('poster.jpg');
    $this->actingAs($this->organizer)->get(route('activities.image', [$activity, 'poster']))->assertOk();
    $this->actingAs($this->organizer)->get(route('activities.image', [$activity, 'venue']))->assertOk();

    $disk->put($folder.'/mine.jpg', 'mine');
    $activity->update(['poster' => 'mine.jpg']);
    ActivitySchedule::whereRelation('series', 'title', 'Job Fair')->update(['poster' => null]);
    $this->seed(ActivityPictureSeeder::class);
    expect($activity->fresh()->poster)->toBe('mine.jpg')->and(ActivitySchedule::whereRelation('series', 'title', 'Job Fair')->value('poster'))->toBe('poster.jpg');
});
