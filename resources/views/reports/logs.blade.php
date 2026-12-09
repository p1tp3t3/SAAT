{{--
    Activity Logs (ReportGeneratorController, administrators): what every user did in the period, newest first, with the
    totals by category (App\Services\SystemReportService::logs).
--}}
@extends('reports.layout')

@section('title', $title)

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Log Entries</div><div class="value">{{ $totals['entries'] }}</div></td>
        <td><div class="muted">Changes</div><div class="value">{{ $totals['changes'] }}</div></td>
        <td><div class="muted">Sign-ins</div><div class="value">{{ $totals['sign_ins'] }}</div></td>
        <td><div class="muted">Failed Sign-ins</div><div class="value">{{ $totals['failed_sign_ins'] }}</div></td>
    </tr>
</table>

<h2>By Category</h2>
<table class="records">
    <thead>
        <tr><th>Category</th><th class="right">Entries</th></tr>
    </thead>
    <tbody>
        @forelse ($byCategory as $row)
            <tr><td>{{ $row['label'] }}</td><td class="right">{{ $row['total'] }}</td></tr>
        @empty
            <tr><td colspan="2">Nothing was logged in this period.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>Activity Logs</h2>
@if ($totals['entries'] > $entries->count())
    <p class="note">The latest {{ number_format($entries->count()) }} of {{ number_format($totals['entries']) }} entries: choose a shorter period to list the others.</p>
@endif
<table class="records">
    <thead>
        <tr><th style="width: 24px">#</th><th>When</th><th>User</th><th>Role</th><th>Category</th><th>Activity</th><th>IP Address</th></tr>
    </thead>
    <tbody>
        @forelse ($entries as $entry)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $entry->created_at?->format('M d, Y h:i A') }}</td>
                <td>{{ $entry->user?->name ?? 'Unknown account' }}</td>
                <td>{{ $entry->user?->roles->first()?->display_name ?? '—' }}</td>
                <td>{{ \App\Support\ActivityLog::CATEGORIES[$entry->category] ?? ucfirst($entry->category) }}</td>
                <td>{{ $entry->description }}</td>
                <td>{{ $entry->ip_address ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7">Nothing was logged in this period.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
