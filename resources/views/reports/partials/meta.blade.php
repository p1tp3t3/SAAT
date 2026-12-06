<table class="meta">
    <tr><td class="muted">Period</td><td>{{ $period }}</td></tr>
    @isset($scope)<tr><td class="muted">Scope</td><td>{{ $scope }}</td></tr>@endisset
    @isset($role)
        <tr><td class="muted">Role</td><td>{{ $role }}</td></tr>
        @if (! empty($program))<tr><td class="muted">Program</td><td>{{ $program }}</td></tr>@endif
        @if (! empty($yearLevel))<tr><td class="muted">Year Level</td><td>{{ $yearLevel }}</td></tr>@endif
    @else
        <tr><td class="muted">Program</td><td>{{ $program ?? 'All programs' }}</td></tr>
    @endisset
</table>
