<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Display formatting shared by the resources (App\Http\Resources): dates in the app's timezone and initials.
 * Records themselves are shaped by the resources.
 */
class Present
{
    public static function date(?CarbonInterface $date, string $format = 'M d, Y'): ?string
    {
        return $date?->copy()->timezone(config('app.timezone'))->format($format);
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);

        if (! $parts) {
            return '?';
        }

        return strtoupper(substr($parts[0], 0, 1).(count($parts) > 1 ? substr($parts[count($parts) - 1], 0, 1) : ''));
    }
}
