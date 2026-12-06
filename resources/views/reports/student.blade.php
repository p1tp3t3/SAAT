{{-- A student's report (RecordReportController::student): their attendance and rolling average analysis. --}}
@extends('reports.layout')

@section('title', 'Student Report')
@section('subtitle'){{ $student['name'] }}{{ $student['id_number'] ? ' · '.$student['id_number'] : '' }}@endsection

@section('content')
<table class="meta">
    <tr><td class="muted">Student</td><td><strong>{{ $student['name'] }}</strong></td></tr>
    <tr><td class="muted">ID number</td><td>{{ $student['id_number'] ?? '—' }}</td></tr>
    <tr><td class="muted">Email</td><td>{{ $student['email'] }}</td></tr>
    <tr><td class="muted">Program</td><td>{{ $student['program'] ?? '—' }}</td></tr>
    <tr><td class="muted">Year level</td><td>{{ $student['year_level'] ?? '—' }}</td></tr>
    <tr><td class="muted">Contact number</td><td>{{ $student['contact_number'] ?? '—' }}</td></tr>
</table>

<h2>Attendance</h2>
<table class="totals">
    <tr>
        <td><div class="muted">Eligible activities</div><div class="value">{{ $stats['eligible'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $stats['attended'] }}</div></td>
        <td><div class="muted">Missed</div><div class="value">{{ $stats['missed'] }}</div></td>
        <td><div class="muted">Attendance rate</div><div class="value">{{ $stats['attendance_rate'] === null ? 'N/A' : $stats['attendance_rate'].'%' }}</div></td>
    </tr>
</table>

<h2>Rolling Average Analysis</h2>
<table class="records">
    <tbody>
        <tr><td class="muted" style="width: 35%">Activities analyzed</td><td>{{ $analysis['activities_analyzed'] }} (the last {{ $analysis['rolling_window'] }})</td></tr>
        <tr><td class="muted">Rolling (moving) average</td><td class="{{ $analysis['below_threshold'] ? 'flag' : '' }}">{{ $analysis['rolling_attendance'] === null ? 'N/A' : $analysis['rolling_attendance'].'%' }}</td></tr>
        <tr><td class="muted">Weighted rolling average</td><td>{{ $analysis['weighted_rolling_average'] === null ? 'N/A' : $analysis['weighted_rolling_average'].'%' }}</td></tr>
        <tr><td class="muted">Trend</td><td>{{ $analysis['trend'] ? ucfirst($analysis['trend']) : 'N/A' }}</td></tr>
        <tr><td class="muted">Absences in a row</td><td>{{ $analysis['consecutive_absences'] }}</td></tr>
        <tr><td class="muted">Attendance alert</td><td class="{{ $analysis['below_threshold'] ? 'flag' : '' }}">{{ $analysis['flag_reason'] ?? 'None: at or above '.round($analysis['threshold']).'%.' }}</td></tr>
    </tbody>
</table>

<h2>Enrollment History</h2>
<table class="records">
    <thead><tr><th>Semester</th><th>Program</th><th>Year level</th><th>Status</th></tr></thead>
    <tbody>
        @forelse ($enrollments as $enrollment)
            <tr>
                <td>{{ $enrollment['semester'] }}{{ $enrollment['is_current'] ? ' (current)' : '' }}</td>
                <td>{{ $enrollment['program'] ?? '—' }}</td>
                <td>{{ $enrollment['year_level'] ?? '—' }}</td>
                <td>{{ ucfirst($enrollment['status']) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">No enrollments.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>Attendance Log</h2>
<table class="records">
    <thead><tr><th>#</th><th>Activity</th><th>Venue</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th class="right">Distance</th></tr></thead>
    <tbody>
        @forelse ($log as $record)
            @php($shots = $photos[$record['id']] ?? [])
            @php($recordPhotos = array_filter(['Time In · '.$record['time_in'] => $shots[0] ?? null, 'Time Out · '.$record['time_out'] => $shots[1] ?? null]))
            <tr class="{{ $recordPhotos ? 'with-photos' : '' }}">
                <td>{{ $loop->iteration }}</td>
                <td>{{ $record['activity_title'] }}</td>
                <td>{{ $record['location'] ?? '—' }}</td>
                <td>{{ $record['date'] }}</td>
                <td>{{ $record['time_in'] }}</td>
                <td>{{ $record['time_out'] }}</td>
                <td>{{ $record['status'] }}</td>
                <td class="right">{{ $record['distance'] }}</td>
            </tr>
            @include('reports.partials.photos', ['photos' => $recordPhotos, 'columns' => 8])
        @empty
            <tr><td colspan="8" class="muted">No check-ins yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
