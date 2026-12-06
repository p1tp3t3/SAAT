{{-- Student Attendance Summary (ReportGeneratorController): each student with an activity day in the period. --}}
@extends('reports.layout')

@section('title'){{ $title }}@endsection

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Students</div><div class="value">{{ $totals['students'] }}</div></td>
        <td><div class="muted">Attended</div><div class="value">{{ $totals['attended'] }}</div></td>
        <td><div class="muted">Missed</div><div class="value">{{ $totals['missed'] }}</div></td>
        <td><div class="muted">Below 75%</div><div class="value">{{ $totals['below'] }}</div></td>
    </tr>
</table>

<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>ID Number</th>
            <th>Student</th>
            <th>Program</th>
            <th>Year Level</th>
            <th class="right">Expected</th>
            <th class="right">Attended</th>
            <th class="right">Late</th>
            <th class="right">Missed</th>
            <th class="right">Rate</th>
            <th class="right">Rolling Avg</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $row['id_number'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['program'] }}</td>
                <td>{{ $row['year_level'] }}</td>
                <td class="right">{{ $row['expected'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td class="right">{{ $row['late'] }}</td>
                <td class="right">{{ $row['missed'] }}</td>
                <td class="right">{{ $row['rate'] }}</td>
                <td class="right {{ $row['below'] ? 'flag' : '' }}">{{ $row['rolling'] }}</td>
            </tr>
        @empty
            <tr><td colspan="11" class="muted">No students had an activity in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="muted note">Expected: the activity days in the period the student could attend (ended days only). Rolling Avg: the moving average of their last activities; marked * below 75%.</p>
@endsection
