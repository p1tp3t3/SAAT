{{-- Activity Summary (ReportGeneratorController): each activity with a day in the period. --}}
@extends('reports.layout')

@section('title'){{ $title }}@endsection

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Activities</div><div class="value">{{ $totals['activities'] }}</div></td>
        <td><div class="muted">Expected</div><div class="value">{{ $totals['expected'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $totals['attended'] }}</div></td>
        <td><div class="muted">Rate</div><div class="value">{{ $totals['rate'] }}</div></td>
    </tr>
</table>

<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>Activity</th>
            <th>Organizer</th>
            <th>Dates</th>
            <th class="right">Days</th>
            <th class="right">Expected</th>
            <th class="right">Attended</th>
            <th class="right">Late</th>
            <th class="right">Missed</th>
            <th class="right">Rate</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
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
            <tr><td colspan="10" class="muted">No activities in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="muted note">Expected: the students each activity is open to, on each of its days that have ended. Late counts as attended.</p>
@endsection
