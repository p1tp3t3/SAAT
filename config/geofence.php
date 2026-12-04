<?php

return [
    'max_accuracy_meters' => env('GEOFENCE_MAX_ACCURACY_METERS', 100),
    'default_radius_meters' => env('GEOFENCE_DEFAULT_RADIUS_METERS', 100),
    // the campus (Pilar College, Zamboanga City): the pin of days saved without one
    'default_latitude' => env('GEOFENCE_DEFAULT_LATITUDE', 6.9091148),
    'default_longitude' => env('GEOFENCE_DEFAULT_LONGITUDE', 122.0655222),
];
