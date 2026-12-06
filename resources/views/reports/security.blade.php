{{--
    Security & Logs (ReportGeneratorController, administrators): sign-ins and sign-in problems, the activity log by
    category, and the security events in the period (App\Services\SystemReportService::security).
--}}
@extends('reports.layout')

@section('title', $title)

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Sign-ins</div><div class="value">{{ $totals['sign_ins'] }}</div></td>
        <td><div class="muted">Failed Sign-ins</div><div class="value">{{ $totals['failed'] }}</div></td>
        <td><div class="muted">Locked Out</div><div class="value">{{ $totals['locked'] }}</div></td>
        <td><div class="muted">Refused</div><div class="value">{{ $totals['refused'] }}</div></td>
        <td><div class="muted">Log Entries</div><div class="value">{{ $totals['entries'] }}</div></td>
    </tr>
</table>

<h2>Activity Log by Category</h2>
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

<h2>Security Events</h2>
<table class="records">
    <thead>
        <tr><th style="width: 24px">#</th><th>When</th><th>Event</th><th>Account</th><th>Details</th><th>IP Address</th></tr>
    </thead>
    <tbody>
        @forelse ($events as $event)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td style="white-space: nowrap">{{ $event->created_at?->format('M d, Y h:i A') }}</td>
                <td>{{ \App\Services\SystemReportService::eventLabel($event->action) }}</td>
                <td>{{ $event->user ? $event->user->name.' ('.$event->user->email.')' : '—' }}</td>
                <td>{{ $event->description }}</td>
                <td>{{ $event->ip_address }}</td>
            </tr>
        @empty
            <tr><td colspan="6">No security events in this period.</td></tr>
        @endforelse
    </tbody>
</table>
<p class="note">Failed: a wrong email or password. Locked out: too many failed attempts in a row. Refused: a deactivated account, or one signed in on another device.</p>
@endsection
