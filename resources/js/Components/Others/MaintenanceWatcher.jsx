import { maintenanceService } from '@/Services/Maintenance/MaintenanceService';
import { Link, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import { useEffect, useState, useSyncExternalStore } from 'react';

/**
 * Running at this moment: turned on, started, not yet ended. The server says whether it was running when it sent the
 * state (active): that is trusted as it is (this device's clock may be a little behind the server's); this device's
 * clock only decides when a schedule starts later or ends.
 */
export function isRunning(maintenance, now = Date.now()) {
    if (!maintenance?.enabled) {
        return false;
    }
    const start = maintenance.starts_at ? Date.parse(maintenance.starts_at) : null;
    const end = maintenance.ends_at ? Date.parse(maintenance.ends_at) : null;
    if (end !== null && end <= now) {
        return false;
    }

    return Boolean(maintenance.active) || start === null || start <= now;
}

/**
 * How often the state is checked anyway: every minute while the live connection (Reverb) is up, in case an update was
 * missed; every 5 seconds while it is not (Reverb not running or not reachable from this device).
 */
const CHECK_LIVE_MS = 60000;
const CHECK_OFFLINE_MS = 5000;

/*
 * One shared state for the whole page (the watcher, the header notice, Settings): one live subscription, however many
 * use it. It follows the server's shared prop on each page, every change over Reverb, and a re-check when the
 * connection comes back, when the tab is shown again, and every minute.
 */
const store = { current: null, listeners: new Set(), started: false };

function setState(next) {
    if (!next || JSON.stringify(next) === JSON.stringify(store.current)) {
        return;
    }
    store.current = next;
    store.listeners.forEach((listener) => listener());
}

function check() {
    maintenanceService
        .status()
        .then(setState)
        .catch(() => null);
}

function start() {
    if (store.started || typeof window === 'undefined') {
        return;
    }
    store.started = true;
    maintenanceService.onChange(setState);
    maintenanceService.onReconnect(check);
    window.addEventListener('focus', check);
    window.addEventListener('online', check);
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && check());
    const loop = () =>
        setTimeout(
            () => {
                check();
                loop();
            },
            maintenanceService.isLive() ? CHECK_LIVE_MS : CHECK_OFFLINE_MS,
        );
    loop();
}

function subscribe(listener) {
    store.listeners.add(listener);
    return () => store.listeners.delete(listener);
}

/**
 * Maintenance mode as it is right now (App\Support\Maintenance::props): live over Reverb (see the store above); it
 * also wakes up when it starts and when it ends, so a schedule takes effect without a reload.
 * Returns { maintenance, running }.
 */
export function useLiveMaintenance() {
    const shared = usePage().props.maintenance ?? null;
    const sharedKey = JSON.stringify(shared);
    const maintenance = useSyncExternalStore(subscribe, () => store.current ?? shared);
    // re-rendered when a schedule starts or ends (the time itself is read at each render)
    const [, setTick] = useState(0);

    useEffect(start, []);
    // a new page brings the server's latest
    useEffect(() => setState(shared), [sharedKey]); // eslint-disable-line react-hooks/exhaustive-deps

    // on time: when it starts, and when it ends
    useEffect(() => {
        const timers = [maintenance?.starts_at, maintenance?.ends_at]
            .map((time) => (time ? Date.parse(time) - Date.now() : null))
            .filter((ms) => ms !== null && ms > 0 && ms < 2 ** 31 - 1)
            .map((ms) => setTimeout(() => setTick((tick) => tick + 1), ms + 500));
        return () => timers.forEach(clearTimeout);
    }, [maintenance]);

    return { maintenance, running: isRunning(maintenance, Date.now()) };
}

/** Each version of a notice can be closed once (until the page is reloaded). */
function useClosable(maintenance, running) {
    const [closed, setClosed] = useState(null);
    const key = `${maintenance?.starts_at}|${maintenance?.ends_at}|${maintenance?.reason}|${running}`;

    return [closed === key, () => setClosed(key)];
}

/** What to tell this user now: { severity, text, action } or null. */
function noticeFor(maintenance, running, isAdmin) {
    if (!maintenance?.enabled) {
        return null;
    }
    if (isAdmin && running) {
        return {
            severity: 'warning',
            text: (
                <>
                    <strong>Maintenance mode is on{maintenance.ends_display ? ` until ${maintenance.ends_display}` : ''}.</strong> Everyone but the administrators is on the
                    maintenance page.
                </>
            ),
            action: (
                <Button component={Link} href={route('admin.settings.index')} color="inherit" size="small">
                    Settings
                </Button>
            ),
        };
    }
    if (!running && maintenance.scheduled) {
        return {
            severity: 'info',
            text: (
                <>
                    <strong>The system will be under maintenance {maintenance.schedule}.</strong>
                    {maintenance.reason_text ? ` ${maintenance.reason_text}` : ''}
                </>
            ),
        };
    }
    return null;
}

/**
 * The header's notice (AuthenticatedLayout, under the top bar): the system will be under maintenance (scheduled),
 * or, for administrators, that it is on. Live, and can be closed.
 */
export function MaintenanceBanner() {
    const { auth } = usePage().props;
    const { maintenance, running } = useLiveMaintenance();
    const [closed, close] = useClosable(maintenance, running);
    const notice = noticeFor(maintenance, running, Boolean(auth?.user?.is_admin));

    if (!notice || closed) {
        return null;
    }

    return (
        <Alert
            square
            severity={notice.severity}
            variant="filled"
            onClose={close}
            action={notice.action}
            icon={<Icon name={notice.severity === 'warning' ? 'warning' : 'cog'} className="h-5 w-5" />}
            sx={{ borderRadius: 0, py: 0.25, flexShrink: 0, alignItems: 'center', '& .MuiAlert-message': { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }}
        >
            {notice.text}
        </Alert>
    );
}

/**
 * On every page (Layouts/index.jsx): follows maintenance mode live.
 * - it starts: everyone but the administrators goes to the maintenance page (a full page load)
 * - it ends: the maintenance page goes back (the dashboard, or the home page for a guest), and the administrators'
 *   sign-in page (open during maintenance only) goes to the usual sign-in page
 * - floating (pages without the header: sign-in, home): the notice, at the bottom; the signed-in pages show it in
 *   the header (MaintenanceBanner)
 */
export default function MaintenanceWatcher({ floating = true }) {
    const { auth } = usePage().props;
    const { maintenance, running } = useLiveMaintenance();
    const [closed, close] = useClosable(maintenance, running);
    const isAdmin = Boolean(auth?.user?.is_admin);
    const onMaintenancePage = route().current('maintenance');
    const onAdminLogin = route().current('admin.login');

    useEffect(() => {
        if (onAdminLogin && !isAdmin && !running) {
            window.location.href = route('login');
            return;
        }
        if (isAdmin || onAdminLogin) {
            return;
        }
        if (running && !onMaintenancePage) {
            window.location.href = route('maintenance');
        } else if (!running && onMaintenancePage) {
            window.location.href = auth?.user ? route('dashboard') : route('home');
        }
    }, [running, isAdmin, onAdminLogin, onMaintenancePage, auth?.user]);

    const notice = floating && !onMaintenancePage ? noticeFor(maintenance, running, isAdmin) : null;
    if (!notice || closed) {
        return null;
    }

    return (
        <Box
            sx={{
                position: 'fixed',
                left: '50%',
                bottom: 16,
                transform: 'translateX(-50%)',
                zIndex: (theme) => theme.zIndex.snackbar,
                width: 'min(720px, calc(100% - 32px))',
                boxShadow: 6,
                borderRadius: 1,
            }}
        >
            <Alert severity={notice.severity} variant="filled" onClose={close} action={notice.action}>
                {notice.text}
            </Alert>
        </Box>
    );
}
