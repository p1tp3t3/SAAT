<?php

namespace App\Events;

use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Support\KioskLink;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Time In or Time Out was recorded (AttendanceController::scan). Broadcast at once (no queue worker needed) on the
 * activity's private channel, so its attendance log and kiosk refresh straight away (Service::broadcast on the
 * page). Only the ids and the time go out: the pages fetch the records themselves, with their own access check.
 */
class AttendanceEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public ActivitySchedule $activity, public Attendance $attendance, public string $mode) {}

    /**
     * activities.{the activity's route key}: for staff who can see the activity (routes/channels.php); and the
     * public channel of its organizer's kiosks, whose name is a secret (KioskLink::channel), as the kiosk is not signed in.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('activities.'.$this->activity->getRouteKey()),
            new Channel(KioskLink::channel((int) $this->activity->organizer_id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'attendance.recorded';
    }

    public function broadcastWith(): array
    {
        return [
            'attendance_id' => $this->attendance->id,
            'date' => $this->attendance->attendance_date?->format('Y-m-d'),
            'mode' => $this->mode,
        ];
    }
}
