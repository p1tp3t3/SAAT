{{--
    Attendance Records (ReportGeneratorController): the check-ins of the report's filters, grouped by activity, then by
    day (the activity and the date are named once, in the group's heading, not on every row).
--}}
@extends('reports.layout')

@section('title', $title ?? 'Attendance Records')

@section('content')
<table class="meta">
    <tr><td class="muted">Period</td><td>{{ $period }}</td></tr>
    <tr><td class="muted">Activity</td><td>{{ $activity ?? 'All activities' }}</td></tr>
    @isset($scope)<tr><td class="muted">Scope</td><td>{{ $scope }}</td></tr>@endisset
    <tr><td class="muted">Program</td><td>{{ $program ?? 'All programs' }}</td></tr>
</table>

<table class="totals">
    <tr>
        <td><div class="muted">Activities</div><div class="value">{{ $attendances->pluck('activity_id')->unique()->count() }}</div></td>
        <td><div class="muted">Records</div><div class="value">{{ $totals['records'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $totals['present'] }}</div></td>
        <td><div class="muted">Late</div><div class="value">{{ $totals['late'] }}</div></td>
        <td><div class="muted">Absent</div><div class="value">{{ $totals['absent'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
    </tr>
</table>

@forelse ($attendances->groupBy('activity_id') as $records)
    @php($first = $records->first()->activity)
    @php($days = $records->groupBy(fn ($attendance) => $attendance->dayDate()))
    @php($numbers = $first ? $first->days()->values()->mapWithKeys(fn ($day, $index) => [$day->dateString() => $index + 1]) : collect())
    <div class="group">
        <h2>{{ $first?->title ?? 'Activity' }}</h2>
        <p class="info">
            {{ $records->count() }} {{ \Illuminate\Support\Str::plural('record', $records->count()) }} ·
            {{ $records->whereIn('status', \App\Models\Attendance::ATTENDED)->count() }} attended ·
            {{ $records->where('status', 'late')->count() }} late
            @if ($first?->organizer) · Organizer: {{ $first->organizer->name }} @endif
        </p>

        @foreach ($days as $date => $dayRecords)
            <h3>
                @if ($first && $first->dayCount() > 1) Day {{ $numbers[$date] ?? '' }} · @endif
                {{ \Illuminate\Support\Carbon::parse($date)->format('l, F d, Y') }}
                ({{ $dayRecords->count() }})
            </h3>
            <table class="records">
                <thead>
                    <tr>
                        <th style="width: 24px">#</th>
                        <th>ID Number</th>
                        <th>Participant</th>
                        <th>Program</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th>Status</th>
                        <th>Method</th>
                        <th class="right">Distance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dayRecords as $attendance)
                        @php($photos = ['Time In · '.$attendance->check_in_time?->format('h:i A') => \App\Support\PdfPhoto::thumb($attendance), 'Time Out · '.$attendance->check_out_time?->format('h:i A') => \App\Support\PdfPhoto::thumb($attendance, 'out')])
                        <tr class="{{ array_filter($photos) ? 'with-photos' : '' }}">
                            <td>{{ $loop->iteration }}</td>
                            <td style="white-space: nowrap">{{ $attendance->user?->id_number }}</td>
                            <td>{{ $attendance->user?->name }}</td>
                            <td>{{ $attendance->user?->program?->abbreviation }}</td>
                            <td>{{ $attendance->check_in_time?->format('h:i A') }}</td>
                            <td>{{ $attendance->check_out_time?->format('h:i A') ?? '—' }}</td>
                            <td>{{ ucfirst((string) $attendance->status) }}</td>
                            <td>{{ ucfirst((string) $attendance->verification_method) }}</td>
                            <td class="right">{{ $attendance->distance_from_event !== null ? number_format((float) $attendance->distance_from_event, 1).' m' : '' }}</td>
                        </tr>
                        @include('reports.partials.photos', ['photos' => $photos, 'columns' => 9])
                    @endforeach
                </tbody>
            </table>
        @endforeach
    </div>
@empty
    <p>No attendance records match these filters.</p>
@endforelse
@endsection
