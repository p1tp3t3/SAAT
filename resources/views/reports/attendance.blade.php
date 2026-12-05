{{-- The attendance report as a PDF (ReportController::exportAttendance): the records of the report page's filters. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance Report</title>
    <style>
        @page { margin: 28px 32px 40px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #0f172a; }
        h1 { font-size: 16px; margin: 0 0 2px; color: #1e3a8a; }
        .muted { color: #64748b; }
        .meta { margin: 0 0 12px; }
        .meta td { padding: 1px 12px 1px 0; }
        .totals { width: 100%; margin: 0 0 12px; border-collapse: separate; border-spacing: 6px 0; }
        .totals td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 20%; }
        .totals .value { font-size: 13px; font-weight: bold; }
        table.records { width: 100%; border-collapse: separate; border-spacing: 0; }
        table.records th { background: #1e3a8a; color: #fff; text-align: left; padding: 5px 6px; font-size: 8px; text-transform: uppercase; }
        table.records td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .right { text-align: right; }
        footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 8px; color: #94a3b8; }
    </style>
</head>
<body>
    <footer>SAAT - Attendance Report - generated {{ $generatedAt->format('M d, Y h:i A') }} by {{ $generatedBy }}</footer>

    <h1>Attendance Report</h1>
    <table class="meta">
        <tr><td class="muted">Period</td><td>{{ $period }}</td></tr>
        <tr><td class="muted">Activity</td><td>{{ $activity ?? 'All activities' }}</td></tr>
        <tr><td class="muted">Program</td><td>{{ $program ?? 'All programs' }}</td></tr>
    </table>

    <table class="totals">
        <tr>
            <td><div class="muted">Records</div><div class="value">{{ $totals['records'] }}</div></td>
            <td><div class="muted">Attended</div><div class="value">{{ $totals['present'] }}</div></td>
            <td><div class="muted">Late</div><div class="value">{{ $totals['late'] }}</div></td>
            <td><div class="muted">Absent</div><div class="value">{{ $totals['absent'] }}</div></td>
            <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
        </tr>
    </table>

    <table class="records">
        <thead>
            <tr>
                <th>#</th>
                <th>Activity</th>
                <th>Participant</th>
                <th>Program</th>
                <th>Check-in</th>
                <th>Check-out</th>
                <th>Status</th>
                <th>Method</th>
                <th class="right">Distance</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($attendances as $attendance)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $attendance->activity?->title }}</td>
                    <td>{{ $attendance->user?->name }}</td>
                    <td>{{ $attendance->user?->program?->abbreviation }}</td>
                    <td>{{ $attendance->check_in_time?->format('M d, Y H:i') }}</td>
                    <td>{{ $attendance->check_out_time?->format('M d, Y H:i') }}</td>
                    <td>{{ ucfirst((string) $attendance->status) }}</td>
                    <td>{{ $attendance->verification_method }}</td>
                    <td class="right">{{ $attendance->distance_from_event !== null ? number_format((float) $attendance->distance_from_event, 1).' m' : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">No attendance records match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
