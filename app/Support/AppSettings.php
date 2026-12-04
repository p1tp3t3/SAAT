<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * The administrator's application settings (Settings page), kept in the cache.
 */
class AppSettings
{
    public const MAX_PARTICIPANTS_DEFAULT = 100;

    /** The maximum participants an activity gets when its own is left blank. */
    public static function maxParticipantsDefault(): int
    {
        return (int) Cache::get('max_participants_default', self::MAX_PARTICIPANTS_DEFAULT);
    }
}
