<?php

namespace App\Models;

use App\Support\ActivityFiles;
use App\Support\RouteKey;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An activity that can be held again and again. Each time it is held is a schedule (App\Models\ActivitySchedule), with its own days,
 * participants, place and attendance:
 *
 *   ACT-2025-0915-01 Founders Day
 *     2025-10-01-01   Day 1, Day 2
 *     2026-10-01-02   Day 1, Day 2
 *
 * Archived once it is no longer used: hidden with all its schedules, and closed to attendance.
 */
class Activity extends Model
{
    protected $fillable = ['title', 'organizer_id', 'archived_at'];

    protected $casts = ['archived_at' => 'datetime'];

    /** A new one gets its activity number; its title is also its folder's (ActivityFiles). */
    protected static function booted(): void
    {
        static::creating(fn (self $series) => $series->activity_number ??= self::nextActivityNumber($series->created_at ?? now()));
        static::updated(function (self $series) {
            if ($series->wasChanged('title')) {
                DB::afterCommit(fn () => ActivityFiles::renameSeries($series));
            }
        });
    }

    /**
     * The next activity number for an activity created on this date: ACT-{year}-{month and day}-{number that day}, e.g.
     * ACT-2026-1208-01. It never changes afterwards. (Two made at the same moment: the second is refused by the unique
     * index and tried again, see ActivityController::store.)
     */
    public static function nextActivityNumber(CarbonInterface $date): string
    {
        $prefix = 'ACT-'.$date->format('Y-md').'-';
        $last = static::query()->where('activity_number', 'like', $prefix.'%')->pluck('activity_number')
            ->max(fn (string $number) => (int) substr($number, strlen($prefix)));

        return $prefix.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT);
    }

    /** Page addresses carry the encrypted id (App\Support\RouteKey). */
    public function getRouteKey(): string
    {
        return RouteKey::encode((int) $this->getKey(), 'activity-series');
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return $field === null ? self::findByKey($value) : null;
    }

    /** The one with this encrypted id, or null. */
    public static function findByKey(mixed $key): ?self
    {
        $id = is_string($key) ? RouteKey::decode($key, 'activity-series') : null;

        return $id === null ? null : static::find($id);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** Each time it is held, the latest first. */
    public function schedules(): HasMany
    {
        return $this->hasMany(ActivitySchedule::class, 'activity_id')->orderByDesc('sequence');
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Whether the user may add schedules to it, archive or delete it: administrators, and the organizer who created it. */
    public function canBeManagedBy(User $user): bool
    {
        return $user->hasRole('Administrator')
            || ($user->organizesActivities() && (int) $this->organizer_id === (int) $user->id);
    }

    /**
     * Whether the user sees its attendance (and reviews its attendance requests): the one who created it; an administrator's
     * (administrators see no attendance) by the activity organizers. See scopeAttendanceSeenBy.
     */
    public function attendanceSeenBy(User $user): bool
    {
        return $user->seesAttendance()
            && ((int) $this->organizer_id === (int) $user->id || ($user->hasRole('Activity Organizer') && (bool) $this->organizer?->hasRole('Administrator')));
    }

    /** The ones whose attendance the user sees (attendanceSeenBy). */
    public function scopeAttendanceSeenBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $series) => $series->where('organizer_id', $user->id)
            ->when($user->hasRole('Activity Organizer'), fn (Builder $series) => $series->orWhereHas('organizer.roles', fn (Builder $roles) => $roles->where('name', 'Administrator'))))
            ->when(! $user->seesAttendance(), fn (Builder $series) => $series->whereRaw('1 = 0'));
    }
}
