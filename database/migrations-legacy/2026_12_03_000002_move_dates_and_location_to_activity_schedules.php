<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The schedule table is the only place an activity's dates are kept, and each day has its own place:
 * activity_schedules gets location, venue_photo (a file name), latitude, longitude and geofence_radius,
 * and activities loses start_date, end_date and those place columns. An activity's start / end are its first
 * day's start and last day's end (Activity::start_date / end_date). The geofence is always on, so
 * geofence_enabled goes too: every day has a pin (a day without one gets the campus, config/geofence.php).
 */
return new class extends Migration
{
    private const PLACE = ['location', 'venue_photo', 'latitude', 'longitude', 'geofence_radius'];

    public function up(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->string('location')->nullable()->after('ends_at');
            $table->string('venue_photo')->nullable()->after('location');
            $table->decimal('latitude', 10, 7)->nullable()->after('venue_photo');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('geofence_radius')->nullable()->after('longitude');
        });

        $now = now();
        DB::table('activities')->orderBy('id')->each(function ($activity) use ($now) {
            $place = collect(self::PLACE)->mapWithKeys(fn ($column) => [$column => $activity->{$column}])->all();

            // an activity without a day yet gets one, from its start to its end
            if ($activity->start_date && ! DB::table('activity_schedules')->where('activity_id', $activity->id)->exists()) {
                DB::table('activity_schedules')->insert([
                    'activity_id' => $activity->id,
                    'date' => substr((string) $activity->start_date, 0, 10),
                    'starts_at' => $activity->start_date,
                    'ends_at' => $activity->end_date ?? $activity->start_date,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // every day takes the activity's place
            DB::table('activity_schedules')->where('activity_id', $activity->id)->update($place);
        });

        // check-in always verifies the location: a day without a pin gets the campus
        DB::table('activity_schedules')->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'))->update([
            'latitude' => config('geofence.default_latitude'),
            'longitude' => config('geofence.default_longitude'),
        ]);
        DB::table('activity_schedules')->whereNull('geofence_radius')->update(['geofence_radius' => config('geofence.default_radius_meters', 100)]);

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date', 'geofence_enabled', ...self::PLACE]);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dateTime('start_date')->nullable()->after('manager_id');
            $table->dateTime('end_date')->nullable()->after('start_date');
            $table->string('location')->nullable()->after('end_date');
            $table->string('venue_photo')->nullable()->after('location');
            $table->decimal('latitude', 10, 7)->nullable()->after('venue_photo');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('geofence_radius')->nullable()->default(100)->after('longitude');
            $table->boolean('geofence_enabled')->default(true)->after('geofence_radius');
        });

        // the activity takes its first day's place, and spans its first start to its last end
        DB::table('activities')->orderBy('id')->each(function ($activity) {
            $days = DB::table('activity_schedules')->where('activity_id', $activity->id)->orderBy('starts_at')->get();
            if ($days->isEmpty()) {
                return;
            }

            $first = $days->first();
            DB::table('activities')->where('id', $activity->id)->update([
                'start_date' => $first->starts_at,
                'end_date' => $days->max('ends_at'),
                ...collect(self::PLACE)->mapWithKeys(fn ($column) => [$column => $first->{$column}])->all(),
            ]);
        });

        Schema::table('activity_schedules', function (Blueprint $table) {
            $table->dropColumn(self::PLACE);
        });
    }
};
