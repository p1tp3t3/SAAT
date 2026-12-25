{{-- An activity's analytics across its schedules (AnalyticsController::generateSeries): the totals of their held days, by schedule and by program. --}}
@extends('reports.layout')

@section('title', 'Activity Analytics Report')
@section('subtitle'){{ $activity->title }}@endsection

@php($rate = fn ($value) => $value === null ? '—' : rtrim(rtrim(number_format($value, 2), '0'), '.').'%')

@section('content')
<table class="meta">
    <tr><td class="muted">Activity no.</td><td>{{ $activity->activity_number }}</td></tr>
    <tr><td class="muted">Organizer</td><td>{{ $activity->organizer?->name ?? '—' }}</td></tr>
    <tr><td class="muted">Schedules</td><td>{{ $summary['schedules'] }} ({{ $summary['held'] }} held)</td></tr>
    <tr><td class="muted">Report covers</td><td>The days held of every schedule (not cancelled, ended)</td></tr>
</table>

<table class="totals">
    <tr>
        <td><div class="muted">Expected</div><div class="value">{{ $summary['expected'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $summary['attended'] }}</div></td>
        <td><div class="muted">Absent</div><div class="value">{{ $summary['absent'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $rate($summary['attendance_rate']) }}</div></td>
    </tr>
</table>

<h2>By Schedule</h2>
<table class="records">
    <thead><tr><th>Schedule</th><th>Schedule no.</th><th>Date</th><th>Status</th><th class="right">Expected</th><th class="right">Attended</th><th class="right">Absent</th><th style="width: 22%"></th><th class="right">Rate</th></tr></thead>
    <tbody>
        @forelse ($schedules as $row)
            <tr>
                <td>{{ $row['title'] }}</td>
                <td>{{ $row['schedule_no'] }}</td>
                <td>{{ $row['dates'] ?? '—' }}</td>
                <td>{{ \App\Models\ActivityDay::statusLabel($row['status']) }}</td>
                <td class="right">{{ $row['held'] ? $row['expected'] : '—' }}</td>
                <td class="right">{{ $row['held'] ? $row['attended'] : '—' }}</td>
                <td class="right">{{ $row['absent'] ?? '—' }}</td>
                <td>@include('reports.partials.bar', ['value' => $row['held'] ? $row['attendance_rate'] : null])</td>
                <td class="right">{{ $row['held'] ? $rate($row['attendance_rate']) : 'Not held yet' }}</td>
            </tr>
        @empty
            <tr><td colspan="9" class="muted">No schedules.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>By Program</h2>
<table class="records">
    <thead><tr><th>Program</th><th class="right">Expected</th><th class="right">Attended</th><th style="width: 35%"></th><th class="right">Rate</th></tr></thead>
    <tbody>
        @forelse ($programs as $row)
            <tr>
                <td>{{ $row['program'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td>@include('reports.partials.bar', ['value' => $row['attendance_rate']])</td>
                <td class="right">{{ $rate($row['attendance_rate']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No schedule has been held yet.</td></tr>
        @endforelse
    </tbody>
</table>
{{-- each year level, then each section (of programs divided into sections) --}}
@foreach (['Year Level' => ['year_level', $yearLevels ?? collect()], 'Section' => ['section', $sections ?? collect()]] as $group => [$key, $list])
    @if ($group === 'Year Level' || collect($list)->isNotEmpty())
    <h2>By {{ $group }}</h2>
    <table class="records">
        <thead><tr><th>{{ $group }}</th><th class="right">Expected</th><th class="right">Attended</th><th style="width: 35%"></th><th class="right">Rate</th></tr></thead>
        <tbody>
            @forelse ($list as $row)
                <tr>
                    <td>{{ $row[$key] }}</td>
                    <td class="right">{{ $row['expected'] }}</td>
                    <td class="right">{{ $row['attended'] }}</td>
                    <td>@include('reports.partials.bar', ['value' => $row['attendance_rate']])</td>
                <td class="right">{{ $rate($row['attendance_rate']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No schedule has been held yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    @endif
@endforeach
<p class="note">Bars: @include('reports.partials.bar-key')</p>
@endsection
