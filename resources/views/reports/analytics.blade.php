{{--
    Attendance Analytics (ReportGeneratorController): the rolling average analysis of each student over the activity
    days in the period: each year level's, program's and each program's year levels', those below the threshold, those whose participation is declining,
    then every student.
--}}
@extends('reports.layout')

@section('title', $title)

@push('styles')
<style>
    .chart .scale { position: relative; height: 9px; }
    .chart .scale span { position: absolute; top: 0; width: 30px; margin-left: -15px; text-align: center; font-weight: normal; }
    .chart tr.part td { font-weight: bold; font-size: 11px; padding: 8px 0 3px; border-bottom: 0; }
</style>
@endpush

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

{{-- each chart: its parts (By Program and Year Level: one per program, each under its name) --}}
@foreach (['Year Level' => ['' => $byYearLevel], 'Program' => ['' => $byProgram], $byProgram->isEmpty() ? 'Section' : 'Program and Year Level' => $byProgramYear] as $group => $parts)
    @if (collect($parts)->flatten(1)->isNotEmpty())
        <h2>By {{ $group }}</h2>
        {{-- a bar chart: each group's rolling average on a 0-100% scale, the line marks the threshold (a program's kept on one page) --}}
        @foreach ($parts as $part => $list)
        <table class="records chart {{ $part !== '' ? 'keep' : '' }}">
            <thead>
                @if ($part !== '')
                    <tr class="part"><td colspan="6">{{ $part }}</td></tr>
                @endif
                <tr>
                    <th style="width: 13%">{{ $group === 'Program' ? $group : (in_array($part, $sectioned ?? [], true) ? 'Section' : 'Year Level') }}</th>
                    <th class="right" style="width: 8%">Students</th>
                    <th class="right" style="width: 8%">Activities</th>
                    <th style="width: 51%">
                        <div class="scale">
                            @foreach ([0, 25, 50, 75, 100] as $tick)
                                <span style="left: {{ $tick }}%">{{ $tick }}%</span>
                            @endforeach
                        </div>
                    </th>
                    <th class="right" style="width: 9%">Rolling Avg</th>
                    <th style="width: 11%">Trend</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($list as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="right">{{ $row['students'] }}</td>
                        <td class="right">{{ $row['analyzed'] }}</td>
                        <td>
                            <div class="track">
                                <div class="bar {{ $row['below'] || $row['bar'] < $threshold ? 'below' : ($row['bar'] < $threshold + 10 ? 'near' : '') }}" style="width: {{ $row['bar'] }}%"></div>
                                <div class="limit" style="left: {{ $threshold }}%"></div>
                            </div>
                        </td>
                        <td class="right {{ $row['below'] ? 'flag' : '' }}">{{ $row['rolling'] }}</td>
                        <td>{{ $row['trend'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @endforeach
    @endif
@endforeach
@if ($byYearLevel->isNotEmpty() || $byProgram->isNotEmpty() || $byProgramYear->isNotEmpty())
<p class="note">
    By year level, by program, and by each program's year levels (or its sections, when it is divided into sections): each group's students together. For each of the group's last {{ $window }} activities in the period,
    attended / expected over all of its days (all of its schedules together); those rates averaged. The bars show it on a 0-100% scale;
    the line in each bar marks the {{ round($threshold) }}% threshold. Marked * below {{ round($threshold) }}%.
    <span class="key"><span style="background: #2e7d32"></span>{{ round($threshold) + 10 }}% and up
    <span style="background: #ed6c02"></span>{{ round($threshold) }}-{{ round($threshold) + 10 }}%
    <span style="background: #d32f2f"></span>below {{ round($threshold) }}%</span>
</p>
@endif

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
                <td>{{ $row['trend'] }}</td>
                <td class="right">{{ $row['absences'] }}</td>
                <td>{{ $row['reason'] }}</td>
            </tr>
        @empty
            <tr><td colspan="9">No student is below the threshold in this period.</td></tr>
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
                <td class="right">{{ $row['absences'] }}</td>
            </tr>
        @empty
            <tr><td colspan="7">No student at or above the threshold has declining participation in this period.</td></tr>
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
                <td>{{ $row['trend'] }}</td>
                <td>{{ $row['confidence'] }}</td>
            </tr>
        @empty
            <tr><td colspan="10">No students had an ended activity day in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="note">
    Rolling Avg: the moving average of each student's last {{ $window }} activities in the period, each one the share of its days they attended (all of its schedules together; late counts as attended).
    Trend compares the newer half of those days with the older half. Marked * below {{ round($threshold) }}%.
    This is an analysis of attendance already recorded, not a prediction.
</p>
@endsection
