{{--
    User Accounts (ReportGeneratorController, administrators): the accounts by role, the students by program, and the
    accounts created in the period (App\Services\SystemReportService::users).
--}}
@extends('reports.layout')

@section('title', $title)

@section('content')
@include('reports.partials.meta')

<table class="totals">
    <tr>
        <td><div class="muted">Accounts</div><div class="value">{{ $totals['accounts'] }}</div></td>
        <td><div class="muted">Active</div><div class="value">{{ $totals['active'] }}</div></td>
        <td><div class="muted">Inactive</div><div class="value">{{ $totals['inactive'] }}</div></td>
        <td><div class="muted">New in the Period</div><div class="value">{{ $totals['new'] }}</div></td>
    </tr>
</table>

<h2>Accounts by Role</h2>
<table class="records">
    <thead>
        <tr><th>Role</th><th class="right">Accounts</th><th class="right">Active</th><th class="right">Inactive</th><th class="right">New in the Period</th></tr>
    </thead>
    <tbody>
        @foreach ($byRole as $role)
            <tr>
                <td>{{ $role['label'] }}</td>
                <td class="right">{{ $role['total'] }}</td>
                <td class="right">{{ $role['active'] }}</td>
                <td class="right">{{ $role['total'] - $role['active'] }}</td>
                <td class="right">{{ $role['new'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h2>Students by Program</h2>
<table class="records">
    <thead>
        <tr><th>Program</th><th class="right">Students</th><th class="right">New in the Period</th></tr>
    </thead>
    <tbody>
        @forelse ($byProgram as $program)
            <tr><td>{{ $program['label'] }}</td><td class="right">{{ $program['students'] }}</td><td class="right">{{ $program['new'] }}</td></tr>
        @empty
            <tr><td colspan="3">No programs yet.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>Accounts Created in the Period</h2>
<table class="records">
    <thead>
        <tr><th style="width: 24px">#</th><th>Name</th><th>Email</th><th>ID Number</th><th>Role</th><th>Program</th><th>Status</th><th>Created</th></tr>
    </thead>
    <tbody>
        @forelse ($newAccounts as $account)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $account->name }}</td>
                <td>{{ $account->email }}</td>
                <td style="white-space: nowrap">{{ $account->id_number }}</td>
                <td>{{ $account->roles->pluck('display_name')->filter()->implode(', ') ?: $account->roles->pluck('name')->implode(', ') }}</td>
                <td>{{ $account->program?->abbreviation ?? ($account->headedPrograms->pluck('abbreviation')->implode(', ') ?: '—') }}</td>
                <td>{{ $account->activate ? 'Active' : 'Inactive' }}</td>
                <td style="white-space: nowrap">{{ $account->created_at?->format('M d, Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="8">No accounts were created in this period.</td></tr>
        @endforelse
    </tbody>
</table>
@if ($newAccounts->count() >= \App\Services\SystemReportService::LIMIT)
    <p class="note">Only the latest {{ \App\Services\SystemReportService::LIMIT }} accounts are listed; narrow the period to see the others.</p>
@endif
@endsection
