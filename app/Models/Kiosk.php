<?php

namespace App\Models;

use App\Events\KioskScanEvent;
use App\Support\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * An attendance kiosk of an organizer ("Kiosk K-7QX4MB", by its kiosk code), used at all of their activities: it shows the one that is on. It has its own link (App\Support\KioskLink) and its own QR code for each day, so
 * an attendance says which kiosk it was taken at. It runs on one device: the one that started it keeps it, also while
 * it is offline, until an organizer disconnects it. Its QR code changes after each student who submits with it.
 */
class Kiosk extends Model
{
    /** Seen within this many seconds: it is running and connected (its feed asks every 30 seconds or less). */
    private const ACTIVE_SECONDS = 75;

    /** How long a replaced QR code still works: for everyone (scanned just before it changed), and for a student who scanned it in time. */
    private const REPLACED_SECONDS = 60;

    private const SCANNED_MINUTES = 10;

    /** How many days ahead it knows its organizer's activities. */
    private const DAYS_AHEAD = 7;

    private const CODE_CHARACTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** The colors of the pins (not the blue of the activity's own pin), in the order they are given. */
    public const COLORS = ['#9333ea', '#ea580c', '#0d9488', '#db2777', '#ca8a04', '#7c2d12', '#16a34a', '#dc2626', '#4b5563', '#65a30d'];

    /** @var Collection<int, ActivitySchedule>|null */
    private ?Collection $activities = null;

    protected $attributes = ['qr_version' => 0, 'qr_used' => false];

    protected $fillable = ['organizer_id', 'qr_version', 'qr_used', 'device_hash', 'last_seen_at', 'latitude', 'longitude', 'accuracy', 'located_at'];

    protected $hidden = ['device_hash'];

    protected $casts = ['qr_version' => 'integer', 'qr_used' => 'boolean', 'last_seen_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'accuracy' => 'float', 'located_at' => 'datetime'];

    /** Addresses carry the encrypted id (/kiosk/terminals/{key}, /kiosks/{key}), not the number (App\Support\RouteKey). */
    public function getRouteKey(): string
    {
        return RouteKey::encode((int) $this->getKey(), 'kiosk');
    }

    /** {kiosk} in a route: the encrypted id; a plain number or a changed key is "not found". */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $id = $field === null ? self::idOf($value) : null;

        return $id === null ? null : $this->newQuery()->whereKey($id)->first();
    }

    /** The id inside an encrypted kiosk key, or null. */
    public static function idOf(mixed $key): ?int
    {
        return is_string($key) ? RouteKey::decode($key, 'kiosk') : null;
    }

    /** A new one gets its kiosk code and its color. */
    protected static function booted(): void
    {
        static::creating(function (self $kiosk) {
            $kiosk->kiosk_code ??= self::newKioskCode();
            $kiosk->color ??= self::newColor($kiosk->organizer_id);
        });
    }

    /** A new kiosk code: K- and 6 random letters and digits (no 0, O, 1 or I, which look alike), e.g. K-7QX4MB. It never changes afterwards. */
    public static function newKioskCode(): string
    {
        do {
            $code = 'K-'.implode('', array_map(fn () => self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)], range(1, 6)));
        } while (static::query()->where('kiosk_code', $code)->exists());

        return $code;
    }

    /** The color for a new kiosk of this organizer: the first one their other kiosks use least. */
    public static function newColor(int $organizerId): string
    {
        $used = static::query()->where('organizer_id', $organizerId)->pluck('color')->countBy(fn (?string $color) => (string) $color);

        return collect(self::COLORS)->sortBy(fn (string $color) => $used->get($color, 0))->first();
    }

    /** The titles of the activities it takes attendance for today. */
    public function today(): array
    {
        return $this->activities()
            ->filter(fn (ActivitySchedule $activity) => $activity->days()->contains(fn (ActivityDay $day) => $day->date->isToday() && $day->status !== 'cancelled' && $day->servedBy($this->id)))
            ->pluck('title')->values()->all();
    }

    /** The kiosks a user can open in Kiosk Management: their own; for activity organizers also the administrators' (to check the attendance there), and for administrators also the activity organizers' and the program heads'. */
    public function scopeOpenTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $kiosks) => $kiosks->where('organizer_id', $user->id)
            ->when($user->hasRole('Activity Organizer'), fn (Builder $kiosks) => $kiosks->orWhereHas('organizer.roles', fn (Builder $roles) => $roles->where('name', 'Administrator')))
            ->when($user->hasRole('Administrator'), fn (Builder $kiosks) => $kiosks->orWhereHas('organizer.roles', fn (Builder $roles) => $roles->whereIn('name', ['Activity Organizer', 'Program Head']))));
    }

    /** Whose it is (users: an activity organizer, a program head or an administrator). */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * The activities it takes attendance for: its organizer's (those with a day it is assigned to, ActivityDay::servedBy), from today to a week ahead (so it goes on with the next day's when
     * it is offline), the first to start first. Read once.
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function activities(): Collection
    {
        return $this->activities ??= self::activitiesOf($this->organizer_id)
            ->filter(fn (ActivitySchedule $activity) => $activity->days()->contains(fn (ActivityDay $day) => $day->servedBy($this->id) && $day->closesAt()->gte(now())))
            ->values();
    }

    /** @return Collection<int, ActivitySchedule> */
    public static function activitiesOf(int $organizerId): Collection
    {
        return ActivitySchedule::query()
            ->notArchived()
            ->organizedBy($organizerId)
            ->whereHas('activityDays', fn ($days) => $days->where('status', '!=', 'cancelled')
                ->whereDate('date', '>=', today()->subDay())
                ->whereDate('date', '<=', today()->addDays(self::DAYS_AHEAD)))
            ->orderByStart()
            ->get()
            ->reject(fn (ActivitySchedule $activity) => $activity->attendanceOver())
            ->values();
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn () => "Kiosk {$this->kiosk_code}");
    }

    /** Its QR code for a day now: made from the day's own code (a new one changes it too), and not possible to guess for another kiosk. */
    public function codeFor(ActivityDay $day): ?string
    {
        return filled($day->qr_code)
            ? substr(hash_hmac('sha256', "kiosk-code|{$this->id}|{$day->slot()}|{$day->qr_code}|{$this->qr_version}", (string) config('app.key')), 0, 32)
            : null;
    }

    /** Its QR codes now: by activity (its route key), then by the day's slot. */
    public function codes(): array
    {
        return $this->activities()->mapWithKeys(fn (ActivitySchedule $activity) => [
            $activity->getRouteKey() => $activity->days()->filter(fn (ActivityDay $day) => $day->servedBy($this->id))->mapWithKeys(fn (ActivityDay $day) => [$day->slot() => $this->codeFor($day)])->all(),
        ])->all();
    }

    /** A student scanned this code and goes on to take their photo: it still works for them when it changes meanwhile. */
    public function keepCodeFor(User $user, string $code, ActivityDay $day): void
    {
        Cache::put(self::codeKey($code, $user->id), $this->codeOf($day), now()->addMinutes(self::SCANNED_MINUTES));
    }

    /** What a code of it is for (replacedCode). */
    private function codeOf(ActivityDay $day): array
    {
        return ['kiosk' => $this->id, 'activity' => (int) $day->activity_schedule_id, 'slot' => $day->slot()];
    }

    /** The kiosk, the activity and the day of a code that was replaced but still works (for this user), or null. */
    public static function replacedCode(string $code, ?int $userId): ?array
    {
        return Cache::get(self::codeKey($code)) ?? ($userId ? Cache::get(self::codeKey($code, $userId)) : null);
    }

    private static function codeKey(string $code, ?int $userId = null): string
    {
        return 'kiosk-code:'.hash('sha256', $code).($userId ? ':'.$userId : '');
    }

    /**
     * A student submitted with its QR code: it gets a new one. Only the next time the kiosk asks (renewCodes; it is told to at
     * once), so a kiosk that is offline keeps the code on its screen working.
     */
    public function codeUsed(): void
    {
        static::whereKey($this->id)->update(['qr_used' => true]);

        // once the student has their answer; without live updates the kiosk asks by itself
        defer(function () {
            try {
                KioskScanEvent::dispatch($this);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /** New QR codes when the ones it shows were used. Only for the kiosk's own device, which shows them next. */
    public function renewCodes(): void
    {
        if (! $this->qr_used) {
            return;
        }

        foreach ($this->activities()->flatMap(fn (ActivitySchedule $activity) => $activity->days()) as $day) {
            if ($code = $this->codeFor($day)) {
                Cache::put(self::codeKey($code), $this->codeOf($day), self::REPLACED_SECONDS);
            }
        }
        $this->update(['qr_version' => $this->qr_version + 1, 'qr_used' => false]);
    }

    /** Its device stops, and another one can start it. */
    public function disconnect(): void
    {
        $this->update(['device_hash' => null, 'last_seen_at' => null, 'latitude' => null, 'longitude' => null, 'accuracy' => null, 'located_at' => null]);
    }

    /** Where its device is, for the maps: the last place it sent, or null when it has not sent one. */
    public function location(): ?array
    {
        return $this->latitude === null || $this->longitude === null ? null : [
            'lat' => $this->latitude,
            'lng' => $this->longitude,
            'accuracy' => $this->accuracy,
            'updated' => $this->located_at?->diffForHumans(),
        ];
    }

    /** "active" (running), "offline" (on a device that has not been heard from), "free" (no device). */
    public function status(): string
    {
        return match (true) {
            $this->device_hash === null => 'free',
            (bool) $this->last_seen_at?->gte(now()->subSeconds(self::ACTIVE_SECONDS)) => 'active',
            default => 'offline',
        };
    }

    /** The cookie that holds its device's token. */
    public function cookieName(): string
    {
        return 'saat_kiosk_'.$this->id;
    }

    /** Whether this token is its device's. */
    public function runsOn(?string $token): bool
    {
        return filled($token) && $this->device_hash !== null && hash_equals($this->device_hash, hash('sha256', $token));
    }

    /** Takes it for a device: the device's token, or null when another device has it (two at once: the first one gets it). */
    public function start(): ?string
    {
        $token = Str::random(40);
        $taken = static::whereKey($this->id)->whereNull('device_hash')->update(['device_hash' => hash('sha256', $token), 'last_seen_at' => now()]);

        return $taken === 1 ? $token : null;
    }

    /** Its device was just heard from (saved at most every 15 seconds). */
    public function seen(): void
    {
        if (! $this->last_seen_at?->gte(now()->subSeconds(15))) {
            $this->update(['last_seen_at' => now()]);
        }
    }

    /** Attendance was taken at it (recorded or requested): it is kept, so the records still say where. */
    public function hasRecords(): bool
    {
        return Attendance::where('kiosk_id', $this->id)->exists()
            || AttendanceRequest::where('kiosk_id', $this->id)->exists();
    }
}
