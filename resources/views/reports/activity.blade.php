{{-- An activity's report (RecordReportController::activity): attendance overall, by day, by program, by section (programs divided into sections), and every check-in. --}}
@extends('reports.layout')

@section('title', 'Activity Report')
@section('subtitle'){{ $activity->title }}@endsection

@section('content')
<table class="meta">
    <tr><td class="muted">Activity no.</td><td>{{ $activity->activity_number }}</td></tr>
    <tr><td class="muted">Schedule</td><td>{{ $activity->schedule_title }}</td></tr>
    <tr><td class="muted">Schedule no.</td><td>{{ $activity->schedule_no }}</td></tr>
    <tr><td class="muted">Organizer</td><td>{{ $activity->organizer?->name ?? '—' }}</td></tr>
    <tr><td class="muted">When</td><td>{{ $days->first()?->date->format('M d, Y') }}{{ $dateCount > 1 ? ' - '.$days->last()->date->format('M d, Y').' ('.$dateCount.' days)' : '' }}</td></tr>
    <tr><td class="muted">Open to</td><td>{{ $audience }}</td></tr>
    <tr><td class="muted">Status</td><td>{{ \App\Models\ActivityDay::statusLabel($activity->status) }}</td></tr>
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
    <thead><tr><th>Day</th><th>Date</th><th>Time</th><th>Venue</th>@if ($separateAudiences)<th>Students</th>@endif<th>Status</th><th class="right">Expected</th><th class="right">Attended</th><th class="right">Late</th><th class="right">Rate</th></tr></thead>
    <tbody>
        @foreach ($byDay as $day)
            <tr>
                <td>{{ $day['label'] }}</td>
                <td>{{ $day['date'] }}</td>
                <td>{{ $day['time'] }}</td>
                <td>{{ $day['location'] ?? '—' }}</td>
                @if ($separateAudiences)<td>@foreach (explode(' · ', $day['audience']) as $line)<div>{{ ucfirst($line) }}</div>@endforeach</td>@endif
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
    <thead><tr><th>Program</th><th class="right">Students</th><th class="right">Expected</th><th class="right">Attended</th><th style="width: 35%"></th><th class="right">Rate</th></tr></thead>
    <tbody>
        @forelse ($byProgram as $row)
            <tr>
                <td>{{ $row['program'] }}</td>
                <td class="right">{{ $row['students'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td>@include('reports.partials.bar', ['value' => $row['expected'] ? $row['attended'] / $row['expected'] * 100 : null])</td>
                <td class="right">{{ $row['rate'] }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">No students.</td></tr>
        @endforelse
    </tbody>
</table>
@if ($bySection->isNotEmpty())
<h2>By Section</h2>
<table class="records">
    <thead><tr><th>Section</th><th class="right">Students</th><th class="right">Expected</th><th class="right">Attended</th><th style="width: 35%"></th><th class="right">Rate</th></tr></thead>
    <tbody>
        @foreach ($bySection as $row)
            <tr>
                <td>{{ $row['section'] }}</td>
                <td class="right">{{ $row['students'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td>@include('reports.partials.bar', ['value' => $row['expected'] ? $row['attended'] / $row['expected'] * 100 : null])</td>
                <td class="right">{{ $row['rate'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endif
<p class="note">Bars: @include('reports.partials.bar-key')</p>

@forelse ($attendances->groupBy(fn ($attendance) => $attendance->slot()) as $slot => $dayRecords)
    @php($firstDay = $loop->first)
    @foreach ($dayRecords as $attendance)
        {{-- a heading stays on the page of its first entry --}}
        @if ($loop->first)
            <div class="keep">
            @if ($firstDay)<h2>Check-ins</h2>@endif
            @include('reports.partials.day', ['slot' => $slot, 'records' => $dayRecords])
        @endif
        @include('reports.partials.check-in', [
            'number' => $loop->iteration,
            'name' => $attendance->user?->name,
            'about' => collect([$attendance->user?->id_number, $sections[$attendance->user_id] ?? $attendance->user?->program?->abbreviation])->filter()->implode(' · '),
            'details' => [
                'Time In' => $attendance->check_in_time?->format('g:i A'),
                'Time Out' => $attendance->check_out_time?->format('g:i A'),
                'Status' => ucfirst((string) $attendance->status),
                'Kiosk Code' => $attendance->kiosk?->kiosk_code,
            ],
            'photos' => ['Time In' => \App\Support\PdfPhoto::thumb($attendance), 'Time Out' => \App\Support\PdfPhoto::thumb($attendance, 'out')],
        ])
        @if ($loop->first)
            </div>
        @endif
    @endforeach
@empty
    <h2>Check-ins</h2>
    <p>No check-ins.</p>
@endforelse
<p class="muted note">Expected: the students it is open to, on each day that has ended. Late counts as attended.</p>
@endsection
