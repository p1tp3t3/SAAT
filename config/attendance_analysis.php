<?php

// the rolling average analysis of attendance (App\Services\AttendanceAnalysisService): data analytics only
return [
    // how many of a participant's latest activities the averages use
    'rolling_window' => (int) env('ATTENDANCE_ROLLING_WINDOW', 5),
    // the newer half of the window this many points better / worse than the older half: improving / declining
    'trend_threshold_points' => (float) env('ATTENDANCE_TREND_THRESHOLD', 5),
    // the attendance alert: participants whose rolling (moving) average attendance falls below this (percent)
    // are flagged, for staff and for the participant themself, once they have this many ended activities
    'alert_threshold' => (float) env('ATTENDANCE_ALERT_THRESHOLD', 75),
    'alert_min_activities' => (int) env('ATTENDANCE_ALERT_MIN_ACTIVITIES', 3),
];
