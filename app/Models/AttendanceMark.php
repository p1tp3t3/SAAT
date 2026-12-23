<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Time In (type in) or the Time Out (type out) of an attendance: when it was taken, its photo, and when the student
 * confirmed they are at the activity. Read and set through the attendance (check_in_time, face_photo_out, ...).
 */
class AttendanceMark extends Model
{
    protected $fillable = ['attendance_id', 'type', 'marked_at', 'face_photo', 'agreed_at'];

    protected $casts = [
        'marked_at' => 'datetime',
        'agreed_at' => 'datetime',
    ];

    protected $hidden = ['face_photo'];

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
