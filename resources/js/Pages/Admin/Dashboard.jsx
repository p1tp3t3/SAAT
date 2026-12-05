import StatCard from '@/Components/Cards/StatCard';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ValueList from '@/Components/Lists/ValueList';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import PageMeta from '@/Components/Others/PageMeta';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

const grid = (columns) => ({ display: 'grid', gap: 3, gridTemplateColumns: columns });

/** Who did it, for a log row. */
const who = (entry) => (entry.user ? <StackedCell primary={entry.user.name} secondary={entry.user.role} /> : <Typography variant="body2">Unknown account</Typography>);

/**
 * The administrator's dashboard: the system itself (accounts, security and the activity log).
 * Activities, attendance and its analytics are the activity organizers'.
 */
export default function Dashboard({ stats, roles, recentActivity, failedSignIns }) {
    const [showFailed, setShowFailed] = useState(false);
    // today's activity log (the app's local date)
    const today = new Date().toLocaleDateString('en-CA');
    const logsToday = (extra = {}) => route('admin.activity-logs.index', { date_from: today, date_to: today, ...extra });

    const viewAll = (
        <Button size="small" component={Link} href={route('admin.activity-logs.index')}>
            View all
        </Button>
    );

    return (
        <>
            <PageMeta title="Dashboard" heading="Dashboard" subtitle="Accounts, security and what is happening in the system" />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(3, minmax(0, 1fr))', lg: 'repeat(6, minmax(0, 1fr))' } }}>
                <StatCard label="Total Users" description="Every account in the system" value={stats.total_users} icon="users" href={route('admin.users.index')} />
                <StatCard
                    label="Active Accounts"
                    description="Accounts that can sign in"
                    value={stats.active_users}
                    icon="checkCircle"
                    href={route('admin.users.index', { status: 'active' })}
                />
                <StatCard
                    label="Deactivated"
                    description="Accounts that cannot sign in"
                    value={stats.inactive_users}
                    icon="lock"
                    href={route('admin.users.index', { status: 'inactive' })}
                />
                <StatCard label="Sign-ins Today" description="Successful sign-ins today" value={stats.sign_ins_today} icon="user" href={logsToday({ category: 'auth' })} />
                <StatCard
                    label="Failed Sign-ins Today"
                    description="Wrong passwords and deactivated accounts trying to sign in, today"
                    value={stats.failed_sign_ins_today}
                    icon="warning"
                    onClick={() => setShowFailed(true)}
                />
                <StatCard label="Changes Today" description="Records people created, changed or deleted today" value={stats.changes_today} icon="pencil" href={logsToday()} />
            </Box>

            <Box sx={{ ...grid({ xs: '1fr', lg: '1fr 2fr' }), mt: 4, alignItems: 'start' }}>
                <ValueList
                    title="Accounts by Role"
                    empty="No roles set up."
                    list={[
                        // each opens the users list of that role
                        ...roles.map((role) => ({ key: role.role, label: role.name, value: role.count, href: route('admin.users.index', { role: role.role }) })),
                    ]}
                />
                <DataTable
                    title="Failed Sign-ins"
                    action={viewAll}
                    searchable={false}
                    rows={failedSignIns}
                    empty="No failed sign-ins."
                    columns={[
                        {
                            key: 'when',
                            label: 'When',
                            render: (entry) => (
                                <Typography variant="body2" sx={{ whiteSpace: 'nowrap' }}>
                                    {entry.when}
                                </Typography>
                            ),
                        },
                        { key: 'description', label: 'What', render: (entry) => entry.description },
                        { key: 'ip_address', label: 'From', render: (entry) => entry.ip_address || '—' },
                    ]}
                />
            </Box>

            <Box sx={{ mt: 4 }}>
                <DataTable
                    title="Recent Activity"
                    action={viewAll}
                    searchable={false}
                    rows={recentActivity}
                    empty="Nothing has been logged yet."
                    columns={[
                        {
                            key: 'when',
                            label: 'When',
                            render: (entry) => (
                                <Typography variant="body2" sx={{ whiteSpace: 'nowrap' }}>
                                    {entry.when}
                                </Typography>
                            ),
                        },
                        { key: 'user', label: 'User', render: who },
                        { key: 'description', label: 'Activity', render: (entry) => entry.description },
                    ]}
                />
            </Box>

            {/* the latest failed sign-ins (from the "Failed Sign-ins Today" card) */}
            <DialogShell show={showFailed} onClose={() => setShowFailed(false)} maxWidth="sm" dismissible labelledBy="failedSignInsTitle">
                <ModalHeader id="failedSignInsTitle" title="Failed Sign-ins" onClose={() => setShowFailed(false)} />
                <ModalBody>
                    {failedSignIns.length === 0 ? (
                        <Typography sx={{ py: 3, textAlign: 'center', color: 'text.secondary' }}>No failed sign-ins.</Typography>
                    ) : (
                        <Box sx={{ display: 'grid', gap: 1.5 }}>
                            {failedSignIns.map((entry) => (
                                <Box key={entry.id} sx={{ p: 1.5, border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                                    <Typography sx={{ fontWeight: 600 }}>{entry.description}</Typography>
                                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                        {[entry.when, entry.ip_address].filter(Boolean).join(' · ')}
                                    </Typography>
                                </Box>
                            ))}
                        </Box>
                    )}
                    <Box sx={{ mt: 2, textAlign: 'right' }}>
                        <Button component={Link} href={route('admin.activity-logs.index', { category: 'auth' })}>
                            Open sign-in log
                        </Button>
                    </Box>
                </ModalBody>
            </DialogShell>
        </>
    );
}
