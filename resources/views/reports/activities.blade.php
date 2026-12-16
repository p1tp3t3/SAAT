{{-- Activity Summary (ReportGeneratorController): each activity with a day in the period. --}}
@extends('reports.layout')

@section('title'){{ $title }}@endsection

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Activities</div><div class="value">{{ $totals['activities'] }}</div></td>
        <td><div class="muted">Schedules</div><div class="value">{{ $totals['schedules'] }}</div></td>
        <td><div class="muted">Expected check-ins</div><div class="value">{{ $totals['expected'] }}</div></td>
        <td><div class="muted">Check-ins</div><div class="value">{{ $totals['attended'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
    </tr>
</table>

<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>Activity No.</th>
            <th>Activity</th>
            <th>Organizer</th>
            <th>Dates</th>
            <th class="right">Days</th>
            <th class="right">Expected check-ins</th>
            <th class="right">Check-ins</th>
            <th class="right">Late</th>
            <th class="right">Missed</th>
            <th class="right">Rate</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $row['activity_number'] }}<br>{{ $row['schedule_no'] }}</td>
                <td>{{ $row['title'] }}</td>
                <td>{{ $row['organizer'] }}</td>
                <td>{{ $row['dates'] }}</td>
                <td class="right">{{ $row['days'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td class="right">{{ $row['late'] }}</td>
                <td class="right">{{ $row['missed'] }}</td>
                <td class="right">{{ $row['rate'] }}</td>
            </tr>
        @empty
            <tr><td colspan="11" class="muted">No activities in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="muted note">Expected check-ins: one for each student on each of the activity’s days (for them) that have ended. Late counts as attended.</p>
@endsection
