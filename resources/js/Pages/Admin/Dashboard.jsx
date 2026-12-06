import RowActions from '@/Components/Buttons/RowActions';
import StatCard from '@/Components/Cards/StatCard';
import ThreatLevelBar from '@/Components/Cards/ThreatLevelBar';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ValueList from '@/Components/Lists/ValueList';
import BlockIpDialog from '@/Components/Modals/BlockIpDialog';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { Link, router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

const grid = (columns) => ({ display: 'grid', gap: 3, gridTemplateColumns: columns });

/** Who did it, for a log row. */
const who = (entry) => (entry.user ? <StackedCell primary={entry.user.name} secondary={entry.user.role} /> : <Typography variant="body2">Unknown account</Typography>);

/**
 * The administrator's dashboard: the system itself (accounts, security and the activity log). From the Security
 * Monitor: the threat level, and the suspicious IP addresses of the last 24 hours (block one from its row).
 * Activities, attendance and its analytics are the activity organizers'.
 */
export default function Dashboard({ stats, roles, recentActivity, failedSignIns, security }) {
    const [showFailed, setShowFailed] = useState(false);
    const [blocking, setBlocking] = useState(null);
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

            <ThreatLevelBar level={security.level} sx={{ mb: 3 }}>
                <Button size="small" variant="outlined" component={Link} href={route('admin.security.index')} startIcon={<Icon name="shield" className="h-4 w-4" />}>
                    Open Security Monitor
                </Button>
            </ThreatLevelBar>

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
                    title="Suspicious IP Addresses"
                    action={
                        <Button size="small" component={Link} href={route('admin.security.index')}>
                            View all
                        </Button>
                    }
                    searchable={false}
                    paginated={false}
                    rows={security.ips}
                    getRowKey={(row) => row.ip}
                    empty="No failed sign-ins in the last 24 hours."
                    columns={[
                        {
                            key: 'ip',
                            label: 'IP Address',
                            render: (row) => (
                                <StackedCell
                                    primary={
                                        <Box component="span" sx={{ fontFamily: 'monospace' }}>
                                            {row.ip}
                                        </Box>
                                    }
                                    secondary={`Last: ${row.last_seen}`}
                                />
                            ),
                        },
                        { key: 'failures', label: 'Failed (24 hours)', align: 'center' },
                        { key: 'accounts', label: 'Accounts Tried', align: 'center' },
                        {
                            key: 'status',
                            label: 'Status',
                            render: (row) =>
                                row.blocked ? (
                                    <StatusChip label="Blocked" tone="error" />
                                ) : row.locked ? (
                                    <StatusChip label="Locked" tone="warning" />
                                ) : (
                                    <StatusChip label="Watching" tone="secondary" />
                                ),
                        },
                        {
                            key: 'actions',
                            label: 'Actions',
                            align: 'right',
                            render: (row) => (
                                <RowActions
                                    actions={[
                                        {
                                            label: 'Block this IP address',
                                            icon: 'ban',
                                            danger: true,
                                            onClick: () => setBlocking(row.ip),
                                            hidden: row.blocked || row.ip === security.yourIp,
                                        },
                                    ]}
                                />
                            ),
                        },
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

            <BlockIpDialog
                show={Boolean(blocking)}
                initialIp={blocking}
                durations={security.durations}
                onClose={() => setBlocking(null)}
                onBlocked={() => router.reload({ only: ['security'] })}
            />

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
