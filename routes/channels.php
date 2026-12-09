<?php

use App\Models\ActivitySchedule;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// an activity's live attendance (App\Events\AttendanceEvent): for whoever can see its attendance log:
// administrators and activity organizers (every activity), and the program head or organizer who created it
Broadcast::channel('activities.{activity}', function ($user, ActivitySchedule $activity) {
    return ActivitySchedule::visibleToStaff($user) || (int) $activity->organizer_id === (int) $user->id;
});
