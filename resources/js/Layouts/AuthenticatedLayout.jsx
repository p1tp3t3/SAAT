import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import BrandLogo from '@/Components/Others/BrandLogo';
import FullscreenToggle from '@/Components/Others/FullscreenToggle';
import Icon from '@/Components/Others/Icon';
import { MaintenanceBanner } from '@/Components/Others/MaintenanceWatcher';
import NotificationMenu from '@/Components/Others/NotificationMenu';
import { usePageMetaHost } from '@/Components/Others/PageMeta';
import SidebarNav, { RAIL_WIDTH, SIDEBAR_WIDTH } from '@/Components/Others/SidebarNav';
import ThemeToggle from '@/Components/Others/ThemeToggle';
import UserMenu from '@/Components/Others/UserMenu';
import { Link, router, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Drawer from '@mui/material/Drawer';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

function navFor(user) {
    // administrators run the system (accounts, programs, kiosks, maintenance and logs), not the activities
    if (user.is_admin) {
        return [
            { key: 'dashboard', label: 'Dashboard', icon: 'home', href: route('dashboard'), active: route().current('dashboard') },
            { key: 'kiosks', label: 'Kiosk Management', icon: 'monitor', href: route('admin.kiosks.index'), active: route().current('admin.kiosks.*') },
            { key: 'programs', label: 'Programs', icon: 'program', href: route('admin.programs.index'), active: route().current('admin.programs.*') },
            {
                key: 'accounts',
                label: 'Accounts',
                icon: 'users',
                children: [
                    { key: 'users', label: 'Users', href: route('admin.users.index'), active: route().current('admin.users.*') },
                    { key: 'sessions', label: 'Sessions', href: route('admin.sessions.index'), active: route().current('admin.sessions.*') },
                ],
            },
            {
                key: 'system',
                label: 'System',
                icon: 'cog',
                children: [
                    { key: 'settings', label: 'Settings', href: route('admin.settings.index'), active: route().current('admin.settings.*') },
                    { key: 'school-years', label: 'School Years', href: route('admin.school-years.index'), active: route().current('admin.school-years.*') },
                    { key: 'backups', label: 'Backups', href: route('admin.backups.index'), active: route().current('admin.backups.*') },
                ],
            },
            // the system's reports: users and the activity logs (attendance and activities are the activity organizers')
            {
                key: 'reports',
                label: 'Reports',
                icon: 'document',
                children: [
                    { key: 'generate-report', label: 'Generate Report', href: route('reports.generate'), active: route().current('reports.generate') },
                    { key: 'users-report', label: 'Users', href: route('admin.system-reports.users'), active: route().current('admin.system-reports.users') },
                    { key: 'activity-logs', label: 'Activity Logs', href: route('admin.activity-logs.index'), active: route().current('admin.activity-logs.*') },
                ],
            },
        ];
    }

    // activity organizers run the activities and attendance; Reports holds its analytics and the reports
    if (user.is_organizer) {
        return [
            { key: 'dashboard', label: 'Dashboard', icon: 'home', href: route('dashboard'), active: route().current('dashboard') },
            { key: 'activities', label: 'Activities', icon: 'calendar', href: route('admin.activities.index'), active: route().current('admin.activities.*') },
            { key: 'kiosks', label: 'Kiosk Management', icon: 'monitor', href: route('admin.kiosks.index'), active: route().current('admin.kiosks.*') },
            {
                key: 'attendance-requests',
                label: 'Attendance Requests',
                icon: 'inbox',
                href: route('admin.attendance-requests.index'),
                active: route().current('admin.attendance-requests.*'),
            },
            { key: 'participants', label: 'Students', icon: 'users', href: route('admin.participants.index'), active: route().current('admin.participants.*') },
            // the programs: view only
            { key: 'programs', label: 'Programs', icon: 'program', href: route('admin.programs.index'), active: route().current('admin.programs.*') },
            {
                key: 'reports',
                label: 'Reports',
                icon: 'document',
                children: [
                    { key: 'generate-report', label: 'Generate Report', href: route('reports.generate'), active: route().current('reports.generate') },
                    { key: 'analytics', label: 'Analytics', href: route('admin.analytics'), active: route().current('admin.analytics') },
                    { key: 'summary', label: 'Summary', href: route('admin.reports.summary'), active: route().current('admin.reports.summary') },
                    { key: 'attendance', label: 'Attendance', href: route('admin.reports.attendance'), active: route().current('admin.reports.attendance') },
                    { key: 'activity-reports', label: 'Activities', href: route('admin.reports.activities'), active: route().current('admin.reports.activities') },
                ],
            },
        ];
    }

    if (user.is_program_head) {
        return [
            { key: 'dashboard', label: 'Dashboard', icon: 'home', href: route('dashboard'), active: route().current('dashboard') },
            {
                key: 'attendance',
                label: 'Attendance',
                icon: 'clipboard',
                href: route('program-head.attendance'),
                active: route().current('program-head.attendance') || route().current('program-head.activity'),
            },
            // the activities they create for their programs
            { key: 'activities', label: 'Activities', icon: 'calendar', href: route('admin.activities.index'), active: route().current('admin.activities.*') },
            { key: 'kiosks', label: 'Kiosk Management', icon: 'monitor', href: route('admin.kiosks.index'), active: route().current('admin.kiosks.*') },
            {
                key: 'attendance-requests',
                label: 'Attendance Requests',
                icon: 'inbox',
                href: route('admin.attendance-requests.index'),
                active: route().current('admin.attendance-requests.*'),
            },
            { key: 'students', label: 'Students', icon: 'users', href: route('program-head.students'), active: route().current('program-head.students*') },
            {
                key: 'reports',
                label: 'Reports',
                icon: 'document',
                children: [
                    { key: 'generate-report', label: 'Generate Report', href: route('reports.generate'), active: route().current('reports.generate') },
                    { key: 'analytics', label: 'Analytics', href: route('program-head.analytics'), active: route().current('program-head.analytics') },
                ],
            },
        ];
    }

    return [
        { key: 'home', label: 'Dashboard', icon: 'home', href: route('dashboard'), active: route().current('dashboard') },
        {
            key: 'activities',
            label: 'Activities',
            icon: 'calendar',
            href: route('participant.activities.index'),
            active: route().current('participant.activities.*'),
        },
        { key: 'scanner', label: 'Scanner', icon: 'qr', href: route('participant.scanner'), active: route().current('participant.scanner') },
        { key: 'history', label: 'Attendance History', icon: 'clock', href: route('participant.history'), active: route().current('participant.history') },
    ];
}

/**
 * The one layout for every signed-in page and every role (given to pages in Layouts/index.jsx):
 * - sidebar with the role's menu: an icon rail that widens on hover (a slide-out drawer below the lg breakpoint)
 * - top bar: fullscreen, dark mode, notifications, then the account block (picture, name, role)
 * - title bar: the page heading and subtitle on the left, the page's action buttons on the right
 *   (from the page's <PageMeta /> and <PageHeader />)
 */
export default function AuthenticatedLayout({ children }) {
    const user = usePage().props.auth.user;
    const [meta, setMeta, MetaProvider] = usePageMetaHost();
    const [drawerOpen, setDrawerOpen] = useState(false);

    useEffect(() => router.on('navigate', () => setDrawerOpen(false)), []);

    const home = { label: 'Dashboard', url: route('dashboard') };
    const heading = meta.heading ?? meta.title ?? '';

    const sidebar = {
        items: navFor(user),
        home,
        caption: roleCaption(user),
    };

    return (
        <MetaProvider value={setMeta}>
            <Box sx={{ display: 'flex', height: '100vh', overflow: 'hidden', bgcolor: 'background.default' }}>
                {/* Desktop: a 72px icon rail that widens over the page on hover */}
                <Box
                    component="aside"
                    sx={{ width: RAIL_WIDTH, flexShrink: 0, position: 'relative', zIndex: (theme) => theme.zIndex.appBar + 1, display: { xs: 'none', lg: 'block' } }}
                >
                    <Box sx={{ position: 'absolute', top: 0, bottom: 0, left: 0 }}>
                        <SidebarNav {...sidebar} hoverExpand />
                    </Box>
                </Box>
                <Drawer open={drawerOpen} onClose={() => setDrawerOpen(false)} sx={{ display: { lg: 'none' } }} slotProps={{ paper: { sx: { width: SIDEBAR_WIDTH } } }}>
                    <SidebarNav {...sidebar} />
                </Drawer>

                <Box sx={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', overflow: 'hidden' }}>
                    {/* maintenance: scheduled (everyone), or on (administrators) */}
                    <MaintenanceBanner />
                    {/* Top bar */}
                    <Paper
                        square
                        elevation={0}
                        component="header"
                        sx={{ height: 64, flexShrink: 0, display: 'flex', alignItems: 'stretch', borderBottom: 1, borderColor: 'divider' }}
                    >
                        <Box sx={{ display: { xs: 'flex', lg: 'none' }, alignItems: 'center', gap: 0.5, pl: 1 }}>
                            <IconButton onClick={() => setDrawerOpen(true)} aria-label="Open menu" sx={{ color: 'text.secondary' }}>
                                <Icon name="menu" className="h-6 w-6" />
                            </IconButton>
                            <Box component={Link} href={home.url} sx={{ display: { xs: 'none', sm: 'block' }, color: 'inherit', textDecoration: 'none' }}>
                                <BrandLogo size={32} compact />
                            </Box>
                        </Box>
                        <CurrentTerm />
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: { xs: 0, sm: 1 }, px: { xs: 0.5, sm: 2 } }}>
                            <FullscreenToggle sx={{ display: { xs: 'none', sm: 'inline-flex' } }} />
                            <ThemeToggle />
                            <NotificationMenu />
                        </Box>
                        <UserMenu user={user} variant="block" />
                    </Paper>

                    {/* Title bar */}
                    <Paper
                        square
                        elevation={1}
                        sx={{
                            position: 'relative',
                            zIndex: 1,
                            flexShrink: 0,
                            px: { xs: 2, md: 4 },
                            py: 1,
                            minHeight: 60,
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            gap: 2,
                            flexWrap: 'wrap',
                        }}
                    >
                        <Box sx={{ minWidth: 0 }}>
                            <Typography component="h1" noWrap sx={{ fontWeight: 700, fontSize: '0.9rem', lineHeight: 1.4, textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                                {heading}
                            </Typography>
                            {/* the page's description (PageHeader subtitle) */}
                            {meta.subtitle && (
                                <Typography component="div" noWrap sx={{ fontSize: '0.8125rem', lineHeight: 1.4, color: 'text.secondary' }}>
                                    {meta.subtitle}
                                </Typography>
                            )}
                        </Box>
                        {/* The page's <PageHeader action /> buttons */}
                        {meta.action && <Box sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap', alignItems: 'center' }}>{meta.action}</Box>}
                    </Paper>

                    <Box component="main" sx={{ flex: 1, overflow: 'auto' }}>
                        {meta.fullBleed ? (
                            children
                        ) : (
                            <Box sx={{ px: { xs: 2, md: 4 }, py: 3 }}>
                                {/* the report pages' filter bar: stays while you move between them */}
                                {meta.filter && <ReportFilterBar {...meta.filter} inLayout />}
                                {children}
                            </Box>
                        )}
                    </Box>
                </Box>
            </Box>
        </MetaProvider>
    );
}

/** The current school year and semester, on the left of the top bar (during a break: the next one, and when it starts). */
function CurrentTerm() {
    const term = usePage().props.currentTerm;

    return (
        <Box sx={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', px: { xs: 1, md: 3 } }}>
            {term && (
                <Box
                    title={term.starts ? `Starts ${term.starts}` : 'Current school year and semester'}
                    sx={{ display: { xs: 'none', sm: 'flex' }, alignItems: 'center', gap: 1, color: 'text.secondary', minWidth: 0 }}
                >
                    <Typography noWrap sx={{ fontSize: '0.875rem' }}>
                        <Box component="span" sx={{ fontWeight: 700, color: 'text.primary' }}>
                            {term.school_year}
                        </Box>
                        {' · '}
                        {term.semester}
                        {term.starts && ` (starts ${term.starts})`}
                    </Typography>
                </Box>
            )}
        </Box>
    );
}

/** Under the logo: the role, with a program head's programs ("Program Head (BSHM, BSTM)") or a student's program and year level. */
function roleCaption(user) {
    const withDetails = (role, details) => (details.length ? `${role} (${details.join(', ')})` : role);

    if (user.is_admin) return 'Admin';
    if (user.is_organizer) return 'Activity Organizer';
    if (user.is_program_head) return withDetails('Program Head', user.headed_programs ?? []);
    return withDetails('Student', [user.program?.abbreviation, user.year_level_label].filter(Boolean));
}
