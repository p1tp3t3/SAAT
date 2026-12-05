<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One day of an activity: its date, that day's start and end time, and where it is held (location name, venue
 * photo, and the map pin and radius check-in is verified against), and its own attendance QR code: a day's QR
 * only checks students in on that day, and its own status (pending, active, completed or cancelled). Attendance
 * is taken per day (attendances.attendance_date = this date).
 */
class ActivitySchedule extends Model
{
    /** Check-in opens this many minutes before a day starts (never before the day itself). */
    public const OPENS_BEFORE_MINUTES = 30;

    public const STATUSES = ['pending', 'active', 'completed', 'cancelled'];

    /** The place of a day (the same fields for every day, or different ones). */
    public const PLACE = ['location', 'venue_photo', 'latitude', 'longitude', 'geofence_radius'];

    protected $fillable = ['activity_id', 'date', 'starts_at', 'ends_at', 'qr_code', 'status', 'location', 'venue_photo', 'latitude', 'longitude', 'geofence_radius'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius' => 'integer',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** The day as 'Y-m-d' (the attendance records' attendance_date). */
    public function dateString(): string
    {
        return $this->date->format('Y-m-d');
    }

    /** When check-in opens for this day: 30 minutes before it starts, but not before midnight of its date. */
    public function opensAt()
    {
        return $this->starts_at->copy()->subMinutes(self::OPENS_BEFORE_MINUTES)->max($this->startOfDate());
    }

    /**
     * When attendance (Time In and Time Out) closes for this day: the end of its date, or its end time if that
     * runs past midnight. Attendance is only taken within the day.
     */
    public function closesAt()
    {
        return $this->startOfDate()->endOfDay()->max($this->ends_at);
    }

    /** Midnight at the start of the day's date (in the app's timezone). */
    private function startOfDate()
    {
        return $this->date->copy()->timezone(config('app.timezone'))->startOfDay();
    }

    /** The status the day's times give it at $at (a cancelled day stays cancelled). */
    public function statusAt($at): string
    {
        return match (true) {
            $this->status === 'cancelled' => 'cancelled',
            $at->lt($this->starts_at) => 'pending',
            $at->lte($this->ends_at) => 'active',
            default => 'completed',
        };
    }

    /** A new QR code for a day (the QR holds the check-in link with this code). */
    public static function newQrCode(): string
    {
        return Str::random(32);
    }

    /** The day has a map pin (check-in is verified against it). */
    public function hasPin(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** The radius of the day's area in metres (the default when none is set). */
    public function radius(): int
    {
        return (int) ($this->geofence_radius ?? config('geofence.default_radius_meters', 100));
    }
}
