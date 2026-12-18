<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;

/**
 * The default location (Settings, administrators): where the maps start and new activity days are placed, and the pin of the days
 * saved without one. Until it is set: the campus (config geofence.default_*, Pilar College).
 */
class DefaultLocation
{
    private const KEY = 'default_location';

    public const CAMPUS = 'Pilar College, R.T. Lim Boulevard, Zamboanga City';

    /** @return array{latitude: float, longitude: float, label: string} */
    public static function get(): array
    {
        $saved = SystemSetting::get(self::KEY);

        return [
            'latitude' => (float) ($saved['latitude'] ?? config('geofence.default_latitude')),
            'longitude' => (float) ($saved['longitude'] ?? config('geofence.default_longitude')),
            // what the maps call it (the corner button, the activity form): the campus until it is set
            'label' => $saved ? 'the default location' : self::CAMPUS,
        ];
    }

    public static function latitude(): float
    {
        return self::get()['latitude'];
    }

    public static function longitude(): float
    {
        return self::get()['longitude'];
    }

    /** @param  array{latitude: float|string, longitude: float|string}  $location */
    public static function save(array $location, ?User $by = null): void
    {
        SystemSetting::put(self::KEY, [
            'latitude' => round((float) $location['latitude'], 7),
            'longitude' => round((float) $location['longitude'], 7),
        ], $by);
    }
}
