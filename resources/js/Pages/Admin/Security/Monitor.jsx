import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import StatCard from '@/Components/Cards/StatCard';
import ThreatLevelBar from '@/Components/Cards/ThreatLevelBar';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import BlockIpDialog from '@/Components/Modals/BlockIpDialog';
import { useConfirm } from '@/Components/Modals/ConfirmProvider';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { useNotice } from '@/Components/Others/NoticeProvider';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { securityService } from '@/Services/Security/SecurityService';
import { router } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Skeleton from '@mui/material/Skeleton';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';

/** How often the page reloads its data (ms): it is always live. */
const REFRESH_EVERY = 15000;

/** The data the page reloads (everything but the fixed lists). */
const LIVE_PROPS = ['level', 'totals', 'ips', 'accounts', 'events', 'blockedIps', 'checkedAt'];

/** Each log's label and colour (others: their description). */
const EVENTS = {
    login: ['Signed in', 'success'],
    logout: ['Signed out', 'secondary'],
    'login.failed': ['Failed sign-in', 'warning'],
    'login.locked': ['Locked out', 'error'],
    'login.refused': ['Refused', 'secondary'],
    'login.blocked': ['Other device', 'info'],
    'admin.security.unlock': ['Unlocked', 'success'],
    'admin.security.block': ['IP blocked', 'error'],
    'admin.security.unblock': ['IP unblocked', 'success'],
    'security.blocked-request': ['Blocked request', 'error'],
};

const TABS = ['logs', 'blocked', 'locked'];

/** The threat level (ThreatLevelBar), when the data was last checked (live), and Refresh. */
function StatusBar({ level, checkedAt, onRefresh, refreshing }) {
    return (
        <ThreatLevelBar level={level} sx={{ mb: 3 }}>
            <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.75, mr: 0.5 }} aria-live="polite">
                <Box
                    sx={{
                        width: 8,
                        height: 8,
                        borderRadius: '50%',
                        bgcolor: 'success.main',
                        boxShadow: (theme) => `0 0 0 4px ${alpha(theme.palette.success.main, 0.2)}`,
                    }}
                />
                <Typography variant="caption" sx={{ color: 'text.secondary', whiteSpace: 'nowrap' }}>
                    Live · {checkedAt}
                </Typography>
            </Box>
            <Button size="small" variant="outlined" onClick={onRefresh} disabled={refreshing} startIcon={<Icon name="refresh" className="h-4 w-4" />}>
                Refresh
            </Button>
        </ThreatLevelBar>
    );
}

/** An IP address, with a "Blocked" or "You" mark. */
function IpCell({ ip, blocked, yours }) {
    if (!ip) {
        return '—';
    }

    return (
        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
            <Typography variant="body2" sx={{ fontFamily: 'monospace' }}>
                {ip}
            </Typography>
            {blocked && <StatusChip label="Blocked" tone="error" />}
            {yours && <StatusChip label="You" tone="info" />}
        </Box>
    );
}

/** A label and its value in the details dialog. */
function Detail({ label, children }) {
    return (
        <Box sx={{ minWidth: 0 }}>
            <Typography variant="caption" sx={{ color: 'text.secondary', display: 'block' }}>
                {label}
            </Typography>
            <Box sx={{ fontWeight: 500, overflowWrap: 'anywhere' }}>{children}</Box>
        </Box>
    );
}

/** One security log in full, fetched when it opens: what happened and why, who, and from where. */
function LogDetailsDialog({ id, yourIp, onClose, onBlock }) {
    const [log, setLog] = useState(null);
    const [failed, setFailed] = useState(null);

    useEffect(() => {
        if (!id) {
            return undefined;
        }
        let current = true;
        setLog(null);
        setFailed(null);
        securityService
            .details(id)
            .then((data) => current && setLog(data.log))
            .catch((error) => current && setFailed(error.message || 'The details could not be loaded.'));
        return () => {
            current = false;
        };
    }, [id]);

    const [label, tone] = log ? (EVENTS[log.action] ?? ['Other', 'secondary']) : [];

    return (
        <DialogShell show={Boolean(id)} onClose={onClose} maxWidth="sm" labelledBy="logDetailsTitle" dismissible>
            <ModalHeader id="logDetailsTitle" title="Security Log Details" onClose={onClose} />
            <ModalBody>
                {failed && <Alert severity="error">{failed}</Alert>}
                {!log && !failed && (
                    <Stack spacing={1.5} sx={{ py: 1 }}>
                        <Skeleton variant="rounded" height={72} />
                        <Skeleton variant="rounded" height={120} />
                        <Skeleton variant="rounded" height={80} />
                    </Stack>
                )}
                {log && (
                    <Stack spacing={2.5} sx={{ pt: 1 }}>
                        <Box>
                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap', mb: 1 }}>
                                <StatusChip label={label} tone={tone} />
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    {log.category} · {log.ago}
                                </Typography>
                            </Box>
                            <Typography sx={{ fontWeight: 700, fontSize: '1.0625rem' }}>{log.description}</Typography>
                        </Box>

                        <Alert severity={tone === 'error' ? 'error' : tone === 'warning' ? 'warning' : 'info'} icon={<Icon name="info" className="h-5 w-5" />}>
                            <Typography variant="body2" sx={{ fontWeight: 600, mb: 0.25 }}>
                                Why
                            </Typography>
                            {log.why}
                        </Alert>

                        <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, minmax(0, 1fr))' } }}>
                            <Detail label="When">{log.at}</Detail>
                            <Detail label="Account">
                                {log.account ? (
                                    <>
                                        {log.account.name}
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                            {log.account.email}
                                            {log.account.role ? ` · ${log.account.role}` : ''}
                                            {log.account.active ? '' : ' · deactivated'}
                                        </Typography>
                                    </>
                                ) : log.email_tried ? (
                                    <>
                                        {log.email_tried}
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                            {log.email_tried_exists ? 'Email tried' : 'No account has this email'}
                                        </Typography>
                                    </>
                                ) : (
                                    '—'
                                )}
                            </Detail>
                            <Detail label="IP Address">
                                <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                                    <IpCell ip={log.ip} blocked={log.ip_blocked} yours={log.ip === yourIp} />
                                    {log.ip_locked && <StatusChip label="Locked" tone="warning" />}
                                </Box>
                            </Detail>
                            <Detail label="Device">{log.device}</Detail>
                            {log.email_tried && <Detail label="Sign-in for this email from this address">{log.account_locked ? 'Locked right now' : 'Not locked'}</Detail>}
                            {log.properties.map((item) => (
                                <Detail key={item.label} label={item.label}>
                                    {item.value}
                                </Detail>
                            ))}
                        </Box>

                        {log.user_agent && (
                            <Detail label="Browser (user agent)">
                                <Typography variant="body2" sx={{ fontFamily: 'monospace', color: 'text.secondary', fontWeight: 400 }}>
                                    {log.user_agent}
                                </Typography>
                            </Detail>
                        )}
                    </Stack>
                )}
            </ModalBody>
            {log?.ip && log.ip !== yourIp && !log.ip_blocked && (
                <ModalFooter>
                    <PrimaryButton color="error" startIcon={<Icon name="ban" className="h-4 w-4" />} onClick={() => onBlock(log.ip)}>
                        Block This IP Address
                    </PrimaryButton>
                </ModalFooter>
            )}
        </DialogShell>
    );
}

/**
 * System > Security Monitor (administrators). On top: the threat level (live: the data reloads every 15 seconds)
 * and four counts. Then the tabs: Security Logs (sign-ins and security events; each with an IP address can block it
 * from its row), Blocked IPs (unblock, or block one by hand) and Locked Sign-ins (the locks in force: unlock).
 */
export default function Monitor({ level, totals, ips, accounts, events, blockedIps, checkedAt, limits, durations, yourIp }) {
    const notify = useNotice();
    const confirm = useConfirm();
    const [tab, setTab] = useState(() => {
        const wanted = new URLSearchParams(window.location.search).get('tab');
        return TABS.includes(wanted) ? wanted : 'logs';
    });
    const [refreshing, setRefreshing] = useState(false);
    const [blocking, setBlocking] = useState(null);
    const [viewing, setViewing] = useState(null);

    const blockedSet = useMemo(() => new Set(blockedIps.map((block) => block.ip)), [blockedIps]);
    const lockedIps = ips.filter((row) => row.locked);
    const lockedAccounts = accounts.filter((row) => row.locked_ips.length);
    // one row per lock: an account from an address, or an address (any email)
    const lockedRows = [
        ...lockedAccounts.flatMap((row) =>
            row.locked_ips.map((lock) => ({
                kind: 'account',
                email: row.email,
                name: row.name,
                ip: lock.ip,
                failures: row.failures,
                unlocks_in: lock.unlocks_in,
                last_seen: row.last_seen,
            })),
        ),
        ...lockedIps.map((row) => ({ kind: 'ip', ip: row.ip, accounts: row.accounts, failures: row.failures, unlocks_in: row.unlocks_in, last_seen: row.last_seen })),
    ];
    const lockCount = lockedRows.length;

    const refresh = () => router.reload({ only: LIVE_PROPS, onStart: () => setRefreshing(true), onFinish: () => setRefreshing(false) });

    // live: reload every 15 seconds while the tab is visible
    useEffect(() => {
        const timer = setInterval(() => document.visibilityState === 'visible' && router.reload({ only: LIVE_PROPS }), REFRESH_EVERY);
        return () => clearInterval(timer);
    }, []);

    const changeTab = (event, value) => {
        setTab(value);
        const url = new URL(window.location.href);
        value === 'logs' ? url.searchParams.delete('tab') : url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url);
    };

    const run = async (call, fallback) => {
        try {
            notify((await call()).message, 'success');
            router.reload({ only: LIVE_PROPS });
        } catch (error) {
            notify(error.message || fallback, 'error');
        }
    };

    const unlockAccount = (email, ip) => run(() => securityService.unlock({ type: 'account', email, ip }), 'Sign-in could not be unlocked.');
    const unlockIp = (ip) => run(() => securityService.unlock({ type: 'ip', ip }), 'Sign-in could not be unlocked.');
    const unblock = async (ip) => {
        if (await confirm({ title: 'Unblock this IP address?', message: `Requests from ${ip} will be accepted again.`, confirmLabel: 'Unblock' })) {
            run(() => securityService.unblock(ip), 'The IP address could not be unblocked.');
        }
    };

    /** A row's block / unblock button for its IP address (none for your own, or without one). */
    const ipActions = (ip) => [
        { label: 'Block this IP address', icon: 'ban', danger: true, onClick: () => setBlocking({ ip }), hidden: !ip || ip === yourIp || blockedSet.has(ip) },
        { label: 'Unblock this IP address', icon: 'lock', onClick: () => unblock(ip), hidden: !ip || !blockedSet.has(ip) },
    ];

    return (
        <>
            <PageMeta title="System - Security Monitor" />
            <PageHeader title="System - Security Monitor" subtitle="Sign-ins and security events as they happen; block an IP address from its log" />

            <StatusBar level={level} checkedAt={checkedAt} onRefresh={refresh} refreshing={refreshing} />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', lg: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard label="Failed Sign-ins (1 hour)" value={totals.failed_hour} icon="x" description={`${totals.failed_day} in the last 24 hours`} />
                <StatCard
                    label="Locked Now"
                    value={lockCount}
                    icon="lock"
                    description="Sign-in locks in force (accounts and IP addresses)"
                    onClick={() => changeTab(null, 'locked')}
                />
                <StatCard label="Blocked IPs" value={blockedIps.length} icon="ban" description="IP addresses an administrator blocked" onClick={() => changeTab(null, 'blocked')} />
                <StatCard label="Active Sessions" value={totals.active_sessions} icon="users" description="Signed in right now" href={route('admin.sessions.index')} />
            </Box>

            <Tabs
                value={tab}
                onChange={changeTab}
                aria-label="Security Monitor"
                variant="scrollable"
                allowScrollButtonsMobile
                sx={{ mb: 2, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600, minHeight: 48 } }}
            >
                <Tab value="logs" label="Security Logs" icon={<Icon name="list" className="h-4 w-4" />} iconPosition="start" />
                <Tab value="blocked" label={`Blocked IPs (${blockedIps.length})`} icon={<Icon name="ban" className="h-4 w-4" />} iconPosition="start" />
                <Tab value="locked" label={`Locked Sign-ins (${lockCount})`} icon={<Icon name="lock" className="h-4 w-4" />} iconPosition="start" />
            </Tabs>

            {tab === 'logs' && (
                <DataTable
                    title="Security Logs"
                    columns={[
                        {
                            key: 'action',
                            label: 'Event',
                            render: (event) => {
                                const [label, tone] = EVENTS[event.action] ?? ['Other', 'secondary'];
                                return <StatusChip label={label} tone={tone} />;
                            },
                        },
                        { key: 'description', label: 'Details', render: (event) => <StackedCell primary={event.description} secondary={event.user} /> },
                        { key: 'ip', label: 'IP Address', render: (event) => <IpCell ip={event.ip} blocked={blockedSet.has(event.ip)} yours={event.ip === yourIp} /> },
                        { key: 'at', label: 'When', render: (event) => <StackedCell primary={event.ago} secondary={event.at} /> },
                        {
                            key: 'actions',
                            label: 'Actions',
                            align: 'right',
                            render: (event) => <RowActions actions={[{ label: 'View details', icon: 'eye', onClick: () => setViewing(event.id) }, ...ipActions(event.ip)]} />,
                        },
                    ]}
                    rows={events}
                    searchPlaceholder="Search logs (event, account, IP address)..."
                    empty="No sign-in or security events yet."
                />
            )}

            {tab === 'blocked' && (
                <DataTable
                    title="Blocked IP Addresses"
                    columns={[
                        { key: 'ip', label: 'IP Address', render: (row) => <IpCell ip={row.ip} /> },
                        {
                            key: 'blocked_at',
                            label: 'Blocked',
                            render: (row) => <StackedCell primary={row.blocked_at} secondary={row.blocked_by ? `by ${row.blocked_by}` : null} />,
                        },
                        { key: 'expires', label: 'Until' },
                        {
                            key: 'actions',
                            label: 'Actions',
                            align: 'right',
                            render: (row) => <RowActions actions={[{ label: 'Unblock this IP address', icon: 'lock', onClick: () => unblock(row.ip) }]} />,
                        },
                    ]}
                    rows={blockedIps}
                    getRowKey={(row) => row.ip}
                    searchPlaceholder="Search blocked IP addresses..."
                    empty="No IP address is blocked. Block one from its log in Security Logs."
                />
            )}

            {tab === 'locked' && (
                <>
                    <DataTable
                        title="Locked Sign-ins"
                        columns={[
                            {
                                key: 'kind',
                                label: 'Type',
                                render: (row) => <StatusChip label={row.kind === 'account' ? 'Account' : 'IP address'} tone={row.kind === 'account' ? 'warning' : 'error'} />,
                            },
                            {
                                key: 'who',
                                label: 'Locked',
                                render: (row) =>
                                    row.kind === 'account' ? (
                                        <StackedCell primary={row.name ?? row.email} secondary={row.name ? row.email : 'No account has this email'} />
                                    ) : (
                                        <StackedCell primary={`${row.accounts} ${row.accounts === 1 ? 'account' : 'accounts'} tried`} secondary="Any email from this address" />
                                    ),
                            },
                            { key: 'ip', label: 'From', render: (row) => <IpCell ip={row.ip} blocked={blockedSet.has(row.ip)} yours={row.ip === yourIp} /> },
                            { key: 'failures', label: 'Failed (24 hours)', align: 'center' },
                            { key: 'unlocks_in', label: 'Time Left', render: (row) => <StackedCell primary={row.unlocks_in} secondary={`Last try ${row.last_seen}`} /> },
                            {
                                key: 'actions',
                                label: 'Actions',
                                align: 'right',
                                render: (row) => (
                                    <RowActions
                                        actions={[
                                            {
                                                label: 'Unlock',
                                                icon: 'lock',
                                                onClick: () => (row.kind === 'account' ? unlockAccount(row.email, row.ip) : unlockIp(row.ip)),
                                            },
                                            ...ipActions(row.ip),
                                        ]}
                                    />
                                ),
                            },
                        ]}
                        rows={lockedRows}
                        getRowKey={(row) => `${row.kind}-${row.email ?? ''}-${row.ip}`}
                        searchPlaceholder="Search locked sign-ins..."
                        empty="Nothing is locked right now."
                    />
                    <Typography variant="caption" component="p" sx={{ mt: 1.5, color: 'text.secondary' }}>
                        Sign-in locks itself: an account after {limits.account.attempts} wrong passwords from one address ({limits.account.minutes} min), and an address after{' '}
                        {limits.ip.attempts} failed sign-ins with any email ({limits.ip.minutes} min). Unlock one to let it try again at once.
                    </Typography>
                </>
            )}

            <LogDetailsDialog
                id={viewing}
                yourIp={yourIp}
                onClose={() => setViewing(null)}
                onBlock={(ip) => {
                    setViewing(null);
                    setBlocking({ ip });
                }}
            />
            <BlockIpDialog
                show={Boolean(blocking)}
                initialIp={blocking?.ip}
                durations={durations}
                onClose={() => setBlocking(null)}
                onBlocked={() => router.reload({ only: LIVE_PROPS })}
            />
        </>
    );
}
