{{-- A student's report (RecordReportController::student): their attendance and rolling average analysis. --}}
@extends('reports.layout')

@section('title', 'Student Analytics')
@section('subtitle'){{ $student['name'] }}{{ $student['id_number'] ? ' · '.$student['id_number'] : '' }}@endsection

@section('content')
<table class="meta">
    <tr><td class="muted">Student</td><td><strong>{{ $student['name'] }}</strong></td></tr>
    <tr><td class="muted">ID number</td><td>{{ $student['id_number'] ?? '—' }}</td></tr>
    <tr><td class="muted">Program</td><td>{{ $student['program'] ?? '—' }}</td></tr>
    <tr><td class="muted">Year level</td><td>{{ $student['year_level'] ?? '—' }}</td></tr>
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
        <tr>
            <td class="muted" style="width: 35%">Rolling (moving) average</td>
            <td>
                @if ($analysis['window'])
                    ({{ collect($analysis['window'])->map(fn ($record) => round($record['score'] * 100))->implode(' + ') }}) / {{ count($analysis['window']) }} =
                    <span class="{{ $analysis['below_threshold'] ? 'flag' : '' }}"><strong>{{ $analysis['rolling_attendance'] }}%</strong></span>
                @else
                    N/A
                @endif
            </td>
        </tr>
        <tr><td class="muted">Trend</td><td>{{ $analysis['trend'] ? ucfirst($analysis['trend']) : 'N/A' }}</td></tr>
        <tr><td class="muted">Absences in a row</td><td>{{ $analysis['consecutive_absences'] }}</td></tr>
        <tr>
            <td class="muted">Decision support</td>
            <td class="{{ $analysis['below_threshold'] ? 'flag' : '' }}">
                @if ($analysis['flag_reason'])
                    {{ $analysis['flag_reason'] }}
                @elseif ($analysis['rolling_attendance'] !== null && $analysis['rolling_attendance'] >= $analysis['threshold'])
                    Moving average attendance meets the {{ round($analysis['threshold']) }}% threshold.
                @else
                    Not enough ended activities yet to flag the student.
                @endif
            </td>
        </tr>
    </tbody>
</table>

@if ($analysis['window'])
    <h2>Activities in the Average</h2>
    <table class="records">
        <thead><tr><th>#</th><th>Activity</th><th>Last day</th><th class="right">Days attended</th><th class="right">Score</th></tr></thead>
        <tbody>
            @foreach ($analysis['window'] as $record)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $record['title'] }}</td>
                    <td>{{ $record['date'] }}</td>
                    <td class="right">{{ $record['attended'] }} of {{ $record['days'] }}</td>
                    <td class="right">{{ round($record['score'] * 100) }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="note">
        How it is computed:<br>
        1. Each activity (all of its schedules together) gets a score: the days attended out of its days. Late counts as attended.<br>
        2. The rolling average is the average score of the student's last {{ $analysis['rolling_window'] }} activities.<br>
        3. The trend compares the newer half of those activities with the older half.<br>
        4. A student is flagged (*) when the rolling average is below {{ round($analysis['threshold']) }}%.
    </p>
@endif
@endsection
