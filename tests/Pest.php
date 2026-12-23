<?php

use App\Models\ActivitySchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** The headers of an Inertia request for only these props of a page (router.reload({ only })). */
function partial(string $component, string $props): array
{
    return ['X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => $props];
}

/**
 * An activity of one day: its start_date / end_date, QR code, status and place (location, latitude, longitude, geofence_radius)
 * become its day in the schedule (the activity itself no longer has them). Without a pin, the day is on the campus.
 */
function makeActivity(array $attributes): ActivitySchedule
{
    $day = ['start_date', 'end_date', 'qr_code', 'status', 'location', 'latitude', 'longitude', 'geofence_radius', 'geofence_enabled'];
    $activity = ActivitySchedule::create(collect($attributes)->except([...$day, 'program_ids'])->all());
    $activity->syncPrograms($attributes['program_ids'] ?? []);

    if (isset($attributes['start_date'])) {
        $start = Carbon::parse($attributes['start_date']);
        $end = Carbon::parse($attributes['end_date'] ?? $start);
        $activity->syncSchedule([[
            'date' => $start->format('Y-m-d'),
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'qr_code' => $attributes['qr_code'] ?? null,
            'status' => $attributes['status'] ?? null,
            'location' => $attributes['location'] ?? null,
            'latitude' => $attributes['latitude'] ?? null,
            'longitude' => $attributes['longitude'] ?? null,
            'geofence_radius' => $attributes['geofence_radius'] ?? null,
        ]]);
    }

    return $activity->fresh();
}

/** The campus pin for an activity form (check-in always verifies the location, so every day needs one). */
function campusPin(): array
{
    return ['latitude' => config('geofence.default_latitude'), 'longitude' => config('geofence.default_longitude')];
}

/** Where a student stands for a check-in at the campus (the pin of days saved without one). */
function atCampus(): array
{
    return ['latitude' => config('geofence.default_latitude'), 'longitude' => config('geofence.default_longitude'), 'accuracy' => 10];
}

/**
 * A report made in the queue (GenerateReportJob; "sync" in the tests): starts it as $user, checks it is done (100 %), then
 * gets its PDF (download: saved instead of shown).
 */
function queuedReport($user, string $url, bool $download = false): TestResponse
{
    $export = test()->actingAs($user)->postJson($url)->assertAccepted()
        ->assertJsonPath('export.status', 'done')->assertJsonPath('export.progress', 100)->json('export');

    return test()->actingAs($user)->get($download ? $export['download_url'] : $export['url']);
}
