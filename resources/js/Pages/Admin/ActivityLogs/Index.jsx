import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import ActivityLogTable from '@/Components/Lists/ActivityLogTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * Reports - Activity Logs (administrators): what everyone did and when, newest first. The report filter bar narrows it
 * to a period (a school year / semester, or a date range), a category and a search (who or what).
 */
export default function Index({ entries, total, limit, filters, categories, roles, programRoles, yearLevelRole, yearLevels, programs, totals, ...term }) {
    return (
        <>
            <PageMeta title="Reports - Activity Logs" />
            <PageHeader title="Reports - Activity Logs" subtitle="What every user did in the system, and when" />

            <ReportFilterBar
                {...term}
                selects={[
                    { key: 'category', label: 'Category', placeholder: 'All categories', options: categories, selected: filters.category ?? null },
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
                search={{ key: 'search', label: 'Search', placeholder: 'Name, email, activity or IP', selected: filters.search ?? null }}
            />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(3, minmax(0, 1fr))' }, mb: 3 }}>
                <StatCard label="Total Changes" value={totals.changes} icon="pencil" description="Records people created, changed or deleted" />
                <StatCard label="Total Sign-ins" value={totals.sign_ins} icon="user" description="Successful sign-ins" />
                <StatCard label="Total Failed Sign-ins" value={totals.failed_sign_ins} icon="warning" description="Wrong passwords and refused (deactivated) accounts" />
            </Box>

            <ActivityLogTable list={entries} total={total} limit={limit} />
        </>
    );
}
