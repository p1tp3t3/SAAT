<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One of the system's own settings (Settings): its key and value (JSON). Read through the cache (every request asks
 * for maintenance mode), which a change clears.
 */
class SystemSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];

    private const CACHE_PREFIX = 'system_setting.';

    /** The setting's value, or the default (also when the table is not there yet: before migrating). */
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $value = Cache::rememberForever(self::CACHE_PREFIX.$key, fn () => [
                'value' => Schema::hasTable('system_settings') ? static::query()->where('key', $key)->value('value') : null,
            ])['value'];
        } catch (Throwable) {
            return $default;
        }

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return $value ?? $default;
    }

    /** Saves the setting's value (by whom) and clears it from the cache. */
    public static function put(string $key, mixed $value, ?User $by = null): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $by?->id]);
        Cache::forget(self::CACHE_PREFIX.$key);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
