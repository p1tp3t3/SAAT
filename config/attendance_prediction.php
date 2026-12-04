<?php

return [
    'rolling_window' => (int) env('ATTENDANCE_PREDICTION_WINDOW', 5),
    'trend_threshold_points' => (float) env('ATTENDANCE_PREDICTION_TREND_THRESHOLD', 5),
    'trend_adjustments' => [
        'improving' => (float) env('ATTENDANCE_PREDICTION_IMPROVING_ADJUSTMENT', 5),
        'stable' => (float) env('ATTENDANCE_PREDICTION_STABLE_ADJUSTMENT', 0),
        'declining' => (float) env('ATTENDANCE_PREDICTION_DECLINING_ADJUSTMENT', -5),
    ],
    // the attendance alert: participants whose rolling (moving) average attendance falls below this (percent)
    // are flagged, for staff and for the participant themself, once they have this many ended activities
    'alert_threshold' => (float) env('ATTENDANCE_ALERT_THRESHOLD', 75),
    'alert_min_activities' => (int) env('ATTENDANCE_ALERT_MIN_ACTIVITIES', 3),
    'risk_thresholds' => [
        'low' => (float) env('ATTENDANCE_PREDICTION_LOW_RISK_THRESHOLD', 80),
        'moderate' => (float) env('ATTENDANCE_PREDICTION_MODERATE_RISK_THRESHOLD', 60),
    ],
];
