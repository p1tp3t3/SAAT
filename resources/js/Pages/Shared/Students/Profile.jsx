import BackButton from '@/Components/Buttons/BackButton';
import StatCard from '@/Components/Cards/StatCard';
import RollingAverageAnalysis from '@/Components/Cards/RollingAverageAnalysis';
import DataTable from '@/Components/Lists/DataTable';
import StudentAttendanceLog from '@/Components/Lists/StudentAttendanceLog';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { pct, ucfirst } from '@/utils/format';
import { Link, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import MuiLink from '@mui/material/Link';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** One line of the About list: the label on the left, the value on the right. */
function Row({ label, children }) {
    return (
        <Box
            sx={{
                display: 'grid',
                gridTemplateColumns: { xs: '1fr', sm: '180px 1fr' },
                gap: { xs: 0.25, sm: 2 },
                py: 1.5,
                borderBottom: 1,
                borderColor: 'divider',
                '&:last-of-type': { borderBottom: 0 },
            }}
        >
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
            <Typography variant="body2" sx={{ overflowWrap: 'anywhere' }}>
                {children || '—'}
            </Typography>
        </Box>
    );
}

/** Where "Back" goes: the list the viewer came from (users / participants / students). */
function backHref(user) {
    if (user.is_admin) return route('admin.users.index', { role: 'Participant' });
    if (user.is_organizer) return route('admin.participants.index');
    return route('program-head.students');
}

/** About: what the header does not already say. */
function About({ student, accountUrl }) {
    return (
        <Paper variant="outlined" sx={{ px: { xs: 2, sm: 3 }, py: 1 }}>
            <Row label="Program">{student.program ? `${student.program_name} (${student.program})` : null}</Row>
            <Row label="Year level">{student.year_level}</Row>
            <Row label="Contact number">{student.contact_number}</Row>
            <Row label="Member since">{student.joined}</Row>
            {accountUrl && (
                <Row label="Account">
                    <MuiLink component={Link} href={accountUrl} underline="hover">
                        {student.active ? 'Active' : 'Deactivated'} · manage account
                    </MuiLink>
                </Row>
            )}
        </Paper>
    );
}

/** Enrollment History: the student's program and year level in each semester, newest first. */
function Enrollments({ enrollments }) {
    return (
        <DataTable
            title="Enrollment History"
            searchable={false}
            paginated={false}
            numbered={false}
            rows={enrollments}
            empty="No enrollments yet."
            columns={[
                {
                    key: 'semester',
                    label: 'Semester',
                    render: (row) => (
                        <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                            <span>{row.semester ?? '—'}</span>
                            {row.is_current && <StatusChip label="Current" tone="success" />}
                        </Stack>
                    ),
                },
                { key: 'program', label: 'Program', render: (row) => row.program ?? '—' },
                { key: 'year_level', label: 'Year Level', render: (row) => row.year_level ?? '—' },
                { key: 'status', label: 'Status', render: (row) => ucfirst(row.status) },
            ]}
        />
    );
}

/** Analytics: attendance numbers, and the rolling average analysis step by step. */
function Analytics({ analytics }) {
    const { stats, analysis, analysisWindow } = analytics;

    return (
        <>
            <Box sx={{ mb: 4, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                <StatCard label="Eligible Activities" value={stats.eligible} icon="calendar" description="Ended activities open to the student" />
                <StatCard label="Attended" value={stats.attended} icon="checkCircle" description="Checked in (on time or late)" />
                <StatCard label="Missed" value={stats.missed} icon="x" description="Eligible but did not check in" />
                <StatCard label="Attendance Rate" value={pct(stats.attendance_rate)} icon="chart" description="Attended out of eligible" />
            </Box>

            <Box sx={{ mb: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: '3fr 2fr' }, alignItems: 'start' }}>
                <RollingAverageAnalysis analysis={analysis} window={analysisWindow} />
                <ContentCard title="Decision Support">
                    {analysis.flag_reason && (
                        <Alert severity={analysis.below_threshold ? 'error' : 'warning'} sx={{ mb: 2 }}>
                            {analysis.flag_reason}
                        </Alert>
                    )}
                    <Typography variant="body2">{analysis.reason}</Typography>
                    <Typography variant="body2" sx={{ fontWeight: 600, mt: 1.5 }}>
                        {analysis.consecutive_absences > 0
                            ? `${analysis.consecutive_absences} absence${analysis.consecutive_absences === 1 ? '' : 's'} in a row: this needs attention.`
                            : 'No consecutive absence pattern detected.'}
                    </Typography>
                    <Typography sx={{ color: 'text.secondary', mt: 1.5 }} variant="body2">
                        This analysis comes from the student&apos;s recent attendance only.
                    </Typography>
                </ContentCard>
            </Box>
        </>
    );
}

/**
 * A student's profile (StudentProfileController), read-only, in tabs: About (who they are), Enrollment History (their
 * program and year level in each semester) and, for activity organizers and program heads, Analytics (their
 * attendance and rolling average); administrators see About and Enrollment History. ?tab=enrollments / ?tab=log / ?tab=analytics
 * opens that tab.
 */
export default function Profile({ student, enrollments, attendanceLog = [], analytics = null, accountUrl = null }) {
    const { auth } = usePage().props;
    const tabs = ['about', 'enrollments', 'log', ...(analytics ? ['analytics'] : [])];
    const [tab, setTab] = useState(() => {
        const wanted = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
        return tabs.includes(wanted) ? wanted : 'about';
    });

    const changeTab = (_, value) => {
        setTab(value);
        const url = new URL(window.location.href);
        if (value !== 'about') url.searchParams.set('tab', value);
        else url.searchParams.delete('tab');
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <>
            <PageMeta title={`${student.name} - Profile`} />
            <PageHeader title="Student Profile" action={<BackButton href={backHref(auth.user)} />} />

            {/* who it is: the photo, the name, and how to reach them */}
            <Box sx={{ mb: 3, display: 'flex', gap: 2, alignItems: 'center' }}>
                <UserAvatar user={student} size={56} />
                <Box sx={{ minWidth: 0 }}>
                    <Typography variant="h6" component="h2" sx={{ fontWeight: 700, lineHeight: 1.3 }}>
                        {student.name}
                        {!student.active && (
                            <Typography component="span" variant="body2" sx={{ ml: 1, color: 'error.main', fontWeight: 600 }}>
                                Deactivated
                            </Typography>
                        )}
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {[student.id_number, student.email].filter(Boolean).join(' · ')}
                    </Typography>
                </Box>
            </Box>

            <Tabs
                value={tab}
                onChange={changeTab}
                aria-label="Student profile"
                sx={{ mb: 3, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
            >
                <Tab value="about" label="About" />
                <Tab value="enrollments" label="Enrollment History" />
                <Tab value="log" label="Attendance Log" />
                {analytics && <Tab value="analytics" label="Analytics" />}
            </Tabs>

            {tab === 'analytics' && analytics ? (
                <Analytics analytics={analytics} />
            ) : tab === 'log' ? (
                <StudentAttendanceLog list={attendanceLog} studentName={student.name} />
            ) : tab === 'enrollments' ? (
                <Enrollments enrollments={enrollments} />
            ) : (
                <About student={student} accountUrl={accountUrl} />
            )}
        </>
    );
}
