{{-- An activity's report (RecordReportController::activity): attendance overall, by day, by program, and every check-in. --}}
@extends('reports.layout')

@section('title', 'Activity Report')
@section('subtitle'){{ $activity->title }}@endsection

@section('content')
<table class="meta">
    <tr><td class="muted">Organizer</td><td>{{ $activity->organizer?->name ?? '—' }}</td></tr>
    <tr><td class="muted">When</td><td>{{ $days->first()?->date->format('M d, Y') }}{{ $days->count() > 1 ? ' - '.$days->last()->date->format('M d, Y').' ('.$days->count().' days)' : '' }}</td></tr>
    <tr><td class="muted">Open to</td><td>{{ $audience }}</td></tr>
    <tr><td class="muted">Status</td><td>{{ ucfirst($activity->status) }}</td></tr>
    <tr><td class="muted">Report covers</td><td>{{ $scope }}</td></tr>
</table>

<table class="totals">
    <tr>
        <td><div class="muted">Students</div><div class="value">{{ $totals['students'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $totals['attended'] }} / {{ $totals['expected'] }}</div></td>
        <td><div class="muted">Late</div><div class="value">{{ $totals['late'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
    </tr>
</table>

<h2>By Day</h2>
<table class="records">
    <thead><tr><th>Day</th><th>Date</th><th>Time</th><th>Venue</th><th>Status</th><th class="right">Expected</th><th class="right">Attended</th><th class="right">Late</th><th class="right">Rate</th></tr></thead>
    <tbody>
        @foreach ($byDay as $day)
            <tr>
                <td>{{ $day['label'] }}</td>
                <td>{{ $day['date'] }}</td>
                <td>{{ $day['time'] }}</td>
                <td>{{ $day['location'] ?? '—' }}</td>
                <td>{{ $day['status'] }}</td>
                <td class="right">{{ $day['expected'] }}</td>
                <td class="right">{{ $day['attended'] }}</td>
                <td class="right">{{ $day['late'] }}</td>
                <td class="right">{{ $day['rate'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h2>By Program</h2>
<table class="records">
    <thead><tr><th>Program</th><th class="right">Students</th><th class="right">Expected</th><th class="right">Attended</th><th class="right">Rate</th></tr></thead>
    <tbody>
        @forelse ($byProgram as $row)
            <tr>
                <td>{{ $row['program'] }}</td>
                <td class="right">{{ $row['students'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td class="right">{{ $row['rate'] }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No students.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>Check-ins</h2>
<table class="records">
    <thead><tr><th>#</th><th>Student</th><th>Program</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th class="right">Distance</th></tr></thead>
    <tbody>
        @forelse ($attendances as $attendance)
            @php($photos = ['Time In · '.$attendance->check_in_time?->format('g:i A') => \App\Support\PdfPhoto::thumb($attendance), 'Time Out · '.$attendance->check_out_time?->format('g:i A') => \App\Support\PdfPhoto::thumb($attendance, 'out')])
            <tr class="{{ array_filter($photos) ? 'with-photos' : '' }}">
                <td>{{ $loop->iteration }}</td>
                <td>{{ $attendance->user?->name }}</td>
                <td>{{ $attendance->user?->program?->abbreviation }}</td>
                <td>{{ $attendance->check_in_time?->format('M d, Y') }}</td>
                <td>{{ $attendance->check_in_time?->format('g:i A') }}</td>
                <td>{{ $attendance->check_out_time?->format('g:i A') ?? '—' }}</td>
                <td>{{ ucfirst((string) $attendance->status) }}</td>
                <td class="right">{{ $attendance->distance_from_event !== null ? number_format((float) $attendance->distance_from_event, 1).' m' : '—' }}</td>
            </tr>
            @include('reports.partials.photos', ['photos' => $photos, 'columns' => 8])
        @empty
            <tr><td colspan="8" class="muted">No check-ins.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="muted note">Expected: the students it is open to, on each day that has ended. Late counts as attended.</p>
@endsection
