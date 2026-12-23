<?php

namespace App\Models;

use App\Models\Concerns\OnActivityDay;
use App\Support\ActivityFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Time In / Time Out sent at the kiosk with an ID number and a photo, waiting for an organizer: approved it becomes an
 * Attendance (at the time the student submitted it), rejected it keeps the reason.
 */
class AttendanceRequest extends Model
{
    use OnActivityDay;

    protected $attributes = ['status' => 'pending'];

    protected $fillable = [
        'client_id',
        'user_id',
        'kiosk_id',
        'mode',
        'submitted_at',
        'face_photo',
        'status',
        'reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The kiosk it was sent at. */
    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** "Time In" | "Time Out" */
    public function modeLabel(): string
    {
        return $this->mode === 'time-out' ? 'Time Out' : 'Time In';
    }

    /** The attendance of the same student and day, if there is one. */
    public function attendance(): ?Attendance
    {
        $dayId = $this->activity_day_id ?? $this->day?->id;

        return $dayId ? Attendance::query()->where('activity_day_id', $dayId)->where('user_id', $this->user_id)->first() : null;
    }

    /** The photo's path on the "local" disk. */
    public function photoPath(): string
    {
        return ActivityFiles::logs($this->activity).'/'.basename($this->face_photo);
    }

    /** The ones this user reviews: those of the activities they created (an administrator's: the activity organizers). */
    public function scopeReviewableBy(Builder $query, User $user): Builder
    {
        return $query->whereHas('activity.series', fn (Builder $series) => $series->attendanceSeenBy($user));
    }
}
