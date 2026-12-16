<?php

namespace App\Models;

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
    protected $attributes = ['session' => 1, 'status' => 'pending'];

    protected $fillable = [
        'client_id',
        'activity_schedule_id',
        'user_id',
        'kiosk_id',
        'attendance_date',
        'session',
        'mode',
        'submitted_at',
        'face_photo',
        'status',
        'reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
        'session' => 'integer',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }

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

    /** The day (time slot) of the activity it is for, or null when the schedule no longer has it. */
    public function day(): ?ActivityDay
    {
        return $this->activity?->dayOfSlot(ActivityDay::slotOf($this->attendance_date->format('Y-m-d'), $this->session));
    }

    /** "Time In" | "Time Out" */
    public function modeLabel(): string
    {
        return $this->mode === 'time-out' ? 'Time Out' : 'Time In';
    }

    /** The attendance of the same student and day, if there is one. */
    public function attendance(): ?Attendance
    {
        return Attendance::query()
            ->where('activity_schedule_id', $this->activity_schedule_id)
            ->where('user_id', $this->user_id)
            ->whereDate('attendance_date', $this->attendance_date)
            ->where('session', $this->session)
            ->first();
    }

    /** The photo's path on the "local" disk. */
    public function photoPath(): string
    {
        return ActivityFiles::logs($this->activity).'/'.basename($this->face_photo);
    }

    /** The ones this user reviews: activity organizers every activity's, program heads those of their own activities. */
    public function scopeReviewableBy(Builder $query, User $user): Builder
    {
        return $user->hasRole('Activity Organizer')
            ? $query
            : $query->whereHas('activity', fn (Builder $activities) => $activities->organizedBy($user->id));
    }
}
