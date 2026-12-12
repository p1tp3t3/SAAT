import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import DataTable, { idNumberColumn, StackedCell } from '@/Components/Lists/DataTable';
import ValueList from '@/Components/Lists/ValueList';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { useListOnDemand } from '@/Hooks/useListOnDemand';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import { useRef, useState } from 'react';

/** The cards that list the accounts: which of them (New: the accounts created in the period, the table's own list). */
const ACCOUNTS = { accounts: () => true, active: (user) => user.activate, inactive: (user) => !user.activate };

/**
 * Reports - Users (administrators): the accounts, by role and students by program, and the accounts created in the
 * period of the report filter (a school year / semester, or a date range), for every role or one (program heads and
 * students: and a program). Clicking a card lists its accounts in the table.
 */
export default function Users({ totals, byRole, byProgram, newAccounts, accounts, periodLabel, roles, programRoles, yearLevelRole, yearLevels, programs, filters, ...term }) {
    const period = periodLabel ?? 'all time';
    const [view, setView] = useState(null);
    const table = useRef(null);
    const { rows, waiting } = useListOnDemand(ACCOUNTS[view] ? 'accounts' : null, accounts);

    const cards = [
        { key: 'accounts', label: 'Accounts', value: totals.accounts, icon: 'users', description: 'Every account' },
        { key: 'active', label: 'Active', value: totals.active, icon: 'check', description: 'Accounts that can sign in' },
        { key: 'inactive', label: 'Inactive', value: totals.inactive, icon: 'x', description: 'Deactivated accounts' },
        { key: 'new', label: 'New', value: totals.new, icon: 'plus', description: `Accounts created: ${period}` },
    ];
    const titles = { accounts: 'All Accounts', active: 'Active Accounts', inactive: 'Inactive Accounts' };
    // the table is further down the page
    const pick = (key) => {
        setView(view === key ? null : key);
        if (view !== key) {
            table.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    return (
        <>
            <PageMeta title="Reports - Users" />
            <PageHeader title="Reports - Users" subtitle={`The accounts of the system · new accounts: ${period}`} />

            <ReportFilterBar
                savedType="users"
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
                {cards.map(({ key, ...card }) => (
                    <StatCard key={key} {...card} selected={view === key} onClick={() => pick(key)} />
                ))}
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

            <Box ref={table} sx={{ scrollMarginTop: 16 }} />
            <DataTable
                key={ACCOUNTS[view] ? view : 'new'}
                title={titles[view] ?? 'New Accounts'}
                action={
                    ACCOUNTS[view] && (
                        <Button size="small" onClick={() => setView(null)}>
                            New accounts
                        </Button>
                    )
                }
                sx={{ mt: 4 }}
                columns={[
                    idNumberColumn(),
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
                rows={ACCOUNTS[view] ? rows.filter(ACCOUNTS[view]) : newAccounts}
                searchPlaceholder="Search accounts..."
                empty={ACCOUNTS[view] ? 'No accounts.' : 'No accounts were created in this period.'}
                {...waiting}
            />
        </>
    );
}
