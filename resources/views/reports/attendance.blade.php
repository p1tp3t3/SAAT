{{--
    Attendance Records (ReportGeneratorController): the check-ins of the report's filters as a list, by activity, then by
    day (the activity and the date are named once, in the headings).
--}}
@extends('reports.layout')

@section('title', $title ?? 'Attendance Records')

@section('content')
<table class="meta">
    <tr><td class="muted">Period</td><td>{{ $period }}</td></tr>
    <tr><td class="muted">Program</td><td>{{ $program ?? 'All programs' }}</td></tr>
    @isset($scope)<tr><td class="muted">Scope</td><td>{{ $scope }}</td></tr>@endisset
</table>

<table class="totals">
    <tr>
        <td><div class="muted">Activities</div><div class="value">{{ $attendances->pluck('activity.activity_id')->unique()->count() }}</div></td>
        <td><div class="muted">Records</div><div class="value">{{ $totals['records'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $totals['present'] }}</div></td>
        <td><div class="muted">Late</div><div class="value">{{ $totals['late'] }}</div></td>
        <td><div class="muted">Absent</div><div class="value">{{ $totals['absent'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
    </tr>
</table>

@forelse ($attendances->groupBy('activity_schedule_id') as $records)
    @php($activity = $records->first()->activity)
    @foreach ($records->groupBy(fn ($attendance) => $attendance->slot()) as $slot => $dayRecords)
        @php($firstDay = $loop->first)
        @foreach ($dayRecords as $attendance)
            {{-- a heading stays on the page of its first entry --}}
            @if ($loop->first)
                <div class="keep">
                @if ($firstDay)
                    <h2 class="group">{{ $activity?->title ?? 'Activity' }}</h2>
                    <p class="info">
                        {{ $records->count() }} {{ \Illuminate\Support\Str::plural('record', $records->count()) }} ·
                        {{ $records->whereIn('status', \App\Models\Attendance::ATTENDED)->count() }} attended ·
                        {{ $records->where('status', 'late')->count() }} late
                        @if ($activity?->organizer) · Organizer: {{ $activity->organizer->name }} @endif
                    </p>
                @endif
                @include('reports.partials.day', ['activity' => $activity, 'slot' => $slot, 'records' => $dayRecords])
            @endif
            @include('reports.partials.check-in', [
                'number' => $loop->iteration,
                'name' => $attendance->user?->name,
                'about' => collect([$attendance->user?->id_number, $attendance->user?->program?->abbreviation])->filter()->implode(' · '),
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
    @endforeach
@empty
    <p>No attendance records match these filters.</p>
@endforelse
@endsection
