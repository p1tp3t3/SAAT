{{--
    Attendance Analytics (ReportGeneratorController): the rolling average analysis of each student over the activity
    days in the period: those below the threshold, those whose participation is declining, then every student.
--}}
@extends('reports.layout')

@section('title', $title)

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Students Analysed</div><div class="value">{{ $totals['students'] }}</div></td>
        <td><div class="muted">Below {{ round($threshold) }}%</div><div class="value">{{ $totals['below'] }}</div></td>
        <td><div class="muted">Declining</div><div class="value">{{ $totals['declining'] }}</div></td>
        <td><div class="muted">Average Rolling Attendance</div><div class="value">{{ $totals['average'] }}</div></td>
    </tr>
</table>

<h2>Students Below the {{ round($threshold) }}% Threshold</h2>
<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>ID Number</th>
            <th>Student</th>
            <th>Program</th>
            <th>Year Level</th>
            <th class="right">Rolling Avg</th>
            <th class="right">Weighted Avg</th>
            <th>Trend</th>
            <th class="right">Absences in a Row</th>
            <th>Reason</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($below as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $row['id_number'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['program'] }}</td>
                <td>{{ $row['year_level'] }}</td>
                <td class="right flag">{{ $row['rolling'] }}</td>
                <td class="right">{{ $row['weighted'] }}</td>
                <td>{{ $row['trend'] }}</td>
                <td class="right">{{ $row['absences'] }}</td>
                <td>{{ $row['reason'] }}</td>
            </tr>
        @empty
            <tr><td colspan="10">No student is below the threshold in this period.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>Declining Participation</h2>
<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>ID Number</th>
            <th>Student</th>
            <th>Program</th>
            <th>Year Level</th>
            <th class="right">Rolling Avg</th>
            <th class="right">Weighted Avg</th>
            <th class="right">Absences in a Row</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($declining as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $row['id_number'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['program'] }}</td>
                <td>{{ $row['year_level'] }}</td>
                <td class="right">{{ $row['rolling'] }}</td>
                <td class="right">{{ $row['weighted'] }}</td>
                <td class="right">{{ $row['absences'] }}</td>
            </tr>
        @empty
            <tr><td colspan="8">No student at or above the threshold has declining participation in this period.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>All Students Analysed</h2>
<table class="records">
    <thead>
        <tr>
            <th>#</th>
            <th>ID Number</th>
            <th>Student</th>
            <th>Program</th>
            <th>Year Level</th>
            <th class="right">Activities</th>
            <th class="right">Attended</th>
            <th class="right">Rolling Avg</th>
            <th class="right">Weighted Avg</th>
            <th>Trend</th>
            <th>Confidence</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $row['id_number'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['program'] }}</td>
                <td>{{ $row['year_level'] }}</td>
                <td class="right">{{ $row['analyzed'] }}</td>
                <td class="right">{{ $row['attended'] }}</td>
                <td class="right {{ $row['below'] ? 'flag' : '' }}">{{ $row['rolling'] }}</td>
                <td class="right">{{ $row['weighted'] }}</td>
                <td>{{ $row['trend'] }}</td>
                <td>{{ $row['confidence'] }}</td>
            </tr>
        @empty
            <tr><td colspan="11">No students had an ended activity day in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="note">
    Rolling Avg: the moving average of each student's last {{ $window }} activity days in the period (late counts as attended; a missed day counts as absent).
    Weighted Avg gives the more recent days more weight. Trend compares the newer half of those days with the older half. Marked * below {{ round($threshold) }}%.
    This is an analysis of attendance already recorded, not a prediction.
</p>
@endsection
