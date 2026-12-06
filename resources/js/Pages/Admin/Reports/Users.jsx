import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ValueList from '@/Components/Lists/ValueList';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';

/**
 * Reports - Users (administrators): the accounts, by role and students by program, and the accounts created in the
 * period of the report filter (a school year / semester, or a date range), for every role or one (program heads and
 * students: and a program).
 */
export default function Users({ totals, byRole, byProgram, newAccounts, periodLabel, roles, programRoles, yearLevelRole, yearLevels, programs, filters, ...term }) {
    const period = periodLabel ?? 'all time';

    return (
        <>
            <PageMeta title="Reports - Users" />
            <PageHeader title="Reports - Users" subtitle={`The accounts of the system · new accounts: ${period}`} />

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

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard label="Accounts" value={totals.accounts} icon="users" description="Every account" />
                <StatCard label="Active" value={totals.active} icon="check" description="Accounts that can sign in" />
                <StatCard label="Inactive" value={totals.inactive} icon="x" description="Deactivated accounts" />
                <StatCard label="New" value={totals.new} icon="plus" description={`Accounts created: ${period}`} />
            </Box>

            <Box sx={{ mt: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ValueList
                    title="Accounts by Role"
                    empty="No accounts yet."
                    list={byRole.map((role) => ({ key: role.key, label: `${role.label} (${role.active} active, ${role.new} new)`, value: role.total }))}
                />
                <ValueList
                    title="Students by Program"
                    empty="No programs yet."
                    list={byProgram.map((program) => ({ key: program.key, label: `${program.label} (${program.new} new)`, value: program.students }))}
                />
            </Box>

            <DataTable
                title="New Accounts"
                sx={{ mt: 4 }}
                columns={[
                    { key: 'name', label: 'Account', render: (user) => <StackedCell primary={user.name} secondary={user.email} /> },
                    {
                        key: 'role',
                        label: 'Role',
                        sortValue: (user) => user.roles[0]?.display_name ?? '',
                        render: (user) => user.roles.map((role) => role.display_name).join(', ') || '—',
                    },
                    {
                        key: 'program',
                        label: 'Program',
                        sortValue: (user) => user.program?.abbreviation ?? user.headed_programs.join(', '),
                        render: (user) => user.program?.abbreviation ?? (user.headed_programs.length ? user.headed_programs.join(', ') : '—'),
                    },
                    {
                        key: 'activate',
                        label: 'Status',
                        render: (user) => <StatusChip label={user.activate ? 'Active' : 'Inactive'} tone={user.activate ? 'success' : 'secondary'} />,
                    },
                    { key: 'created_at', label: 'Created' },
                ]}
                rows={newAccounts}
                searchPlaceholder="Search accounts..."
                empty="No accounts were created in this period."
            />
        </>
    );
}
