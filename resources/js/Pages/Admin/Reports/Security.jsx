import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ValueList from '@/Components/Lists/ValueList';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';

const EVENTS = {
    'login.failed': ['Failed sign-in', 'warning'],
    'login.locked': ['Locked out', 'error'],
    'login.refused': ['Refused (deactivated)', 'secondary'],
    'login.blocked': ['Refused (another device)', 'info'],
};

/**
 * Reports - Security & Logs (administrators): sign-ins and sign-in problems, the activity log by category, and the
 * security events, in the period of the report filter (a school year / semester, or a date range).
 */
export default function Security({ totals, byCategory, events, periodLabel, roles, programRoles, yearLevelRole, yearLevels, programs, filters, ...term }) {
    const period = periodLabel ?? 'all time';

    return (
        <>
            <PageMeta title="Reports - Security & Logs" />
            <PageHeader title="Reports - Security & Logs" subtitle={`Sign-ins, security events and the activity log · ${period}`} />

            <ReportFilterBar
                {...term}
                selects={[
                    { key: 'role', label: 'Role', placeholder: 'All roles', options: roles, selected: filters.role ?? null },
                    {
                        key: 'year_level',
                        label: 'Year Level',
                        placeholder: 'All year levels',
                        options: yearLevels,
                        selected: filters.year_level ?? null,
                        when: { key: 'role', values: [yearLevelRole] },
                    },
                ]}
                programs={programs}
                selectedProgram={filters.program_id ?? null}
                programWhen={{ key: 'role', values: programRoles }}
            />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(3, minmax(0, 1fr))', xl: 'repeat(6, minmax(0, 1fr))' } }}>
                <StatCard label="Sign-ins" value={totals.sign_ins} icon="check" description="Successful sign-ins" />
                <StatCard label="Failed" value={totals.failed} icon="x" description="Wrong email or password" />
                <StatCard label="Locked Out" value={totals.locked} icon="lock" description="Too many failed attempts in a row" />
                <StatCard label="Refused" value={totals.refused} icon="x" description="Deactivated accounts, or signed in on another device" />
                <StatCard label="Log Entries" value={totals.entries} icon="document" description="Everything recorded in the activity log" />
                <StatCard label="Active Sessions" value={totals.active_sessions} icon="users" description="Signed in right now (not limited to the period)" />
            </Box>

            <Box sx={{ mt: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: '1fr 2fr' }, alignItems: 'start' }}>
                <ValueList
                    title="Activity Log by Category"
                    empty="Nothing was logged in this period."
                    list={byCategory.map((row) => ({ key: row.key, label: row.label, value: row.total, href: route('admin.activity-logs.index', { category: row.key }) }))}
                />
                <DataTable
                    title="Security Events"
                    columns={[
                        { key: 'when', label: 'When', sortValue: (event) => event.when_iso },
                        {
                            key: 'action',
                            label: 'Event',
                            render: (event) => <StatusChip label={(EVENTS[event.action] ?? [event.action])[0]} tone={(EVENTS[event.action] ?? [null, 'secondary'])[1]} />,
                        },
                        {
                            key: 'user',
                            label: 'Account',
                            sortValue: (event) => event.user?.name ?? '',
                            render: (event) => (event.user ? <StackedCell primary={event.user.name} secondary={event.user.email} /> : '—'),
                        },
                        { key: 'description', label: 'Details' },
                        { key: 'ip_address', label: 'IP Address' },
                    ]}
                    rows={events}
                    searchPlaceholder="Search events..."
                    empty="No security events in this period."
                />
            </Box>
        </>
    );
}
