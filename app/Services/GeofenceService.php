<?php

namespace App\Services;

class GeofenceService
{
    public function check(
        float $eventLatitude,
        float $eventLongitude,
        float $participantLatitude,
        float $participantLongitude,
        float $radiusMeters,
        ?float $accuracyMeters = null
    ): array {
        $distance = $this->distanceInMeters(
            $eventLatitude,
            $eventLongitude,
            $participantLatitude,
            $participantLongitude
        );

        $accuracyMeters = max(0, $accuracyMeters ?? 0);
        $effectiveRadius = $radiusMeters + $accuracyMeters;
        $inside = $distance <= $effectiveRadius;

        return [
            'inside' => $inside,
            'uncertain' => $inside && $distance > $radiusMeters,
            'verification_status' => $distance <= $radiusMeters
                ? 'clearly_inside'
                : ($inside ? 'potentially_inside' : 'clearly_outside'),
            'distance' => round($distance, 2),
            'accuracy' => round($accuracyMeters, 2),
            'effective_radius' => round($effectiveRadius, 2),
        ];
    }

    public function distanceInMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;

        $lat1Rad = deg2rad($lat1);
        $lon1Rad = deg2rad($lon1);
        $lat2Rad = deg2rad($lat2);
        $lon2Rad = deg2rad($lon2);

        $deltaLat = $lat2Rad - $lat1Rad;
        $deltaLon = $lon2Rad - $lon1Rad;

        $a = sin($deltaLat / 2) * sin($deltaLat / 2)
            + cos($lat1Rad) * cos($lat2Rad)
            * sin($deltaLon / 2) * sin($deltaLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
