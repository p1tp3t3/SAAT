import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import { AboutList, AboutRow, EnrollmentHistoryTable, ProfileHeader, ProfileTabs } from '@/Components/Cards/ProfileSections';
import RollingAverageAnalysis from '@/Components/Cards/RollingAverageAnalysis';
import StatCard from '@/Components/Cards/StatCard';
import StudentAttendanceLog from '@/Components/Lists/StudentAttendanceLog';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pct } from '@/utils/format';
import { Link, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import MuiLink from '@mui/material/Link';
import Typography from '@mui/material/Typography';

/** Where "Back" goes: the list the viewer came from (users / participants / students). */
function backHref(user) {
    if (user.is_admin) return route('admin.users.index', { role: 'Participant' });
    if (user.is_organizer) return route('admin.participants.index');
    return route('program-head.students');
}

/** Analytics: attendance numbers, and the rolling average analysis step by step. */
function Analytics({ analytics, studentId }) {
    const { stats, analysis, analysisWindow } = analytics;

    return (
        <>
            {/* the student's report: their attendance and rolling average analysis, as a PDF */}
            <Box sx={{ mb: 2, display: 'flex', justifyContent: 'flex-end' }}>
                <GenerateReportButton href={route('reports.student.pdf', studentId)} />
            </Box>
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
 * A student's profile (StudentProfileController), read-only, in tabs: About, Enrollment History, Attendance Log and,
 * for activity organizers and program heads, Analytics (their attendance and rolling average). The same design as
 * My Profile (ProfileSections). ?tab=enrollments / ?tab=log / ?tab=analytics opens that tab.
 */
export default function Profile({ student, enrollments, attendanceLog = [], analytics = null, accountUrl = null }) {
    const { auth } = usePage().props;

    return (
        <>
            <PageMeta title={`${student.name} - Profile`} />
            <PageHeader title="Student Profile" action={<BackButton href={backHref(auth.user)} />} />

            <ProfileHeader
                person={student}
                line={[student.id_number, student.email].filter(Boolean).join(' · ')}
                note={
                    !student.active && (
                        <Typography component="span" variant="body2" sx={{ ml: 1, color: 'error.main', fontWeight: 600 }}>
                            Deactivated
                        </Typography>
                    )
                }
            />

            <ProfileTabs
                tabs={[
                    {
                        value: 'about',
                        label: 'About',
                        content: (
                            <AboutList>
                                <AboutRow label="Program">{student.program ? `${student.program_name} (${student.program})` : null}</AboutRow>
                                <AboutRow label="Year level">{student.year_level}</AboutRow>
                                <AboutRow label="Contact number">{student.contact_number}</AboutRow>
                                <AboutRow label="Member since">{student.joined}</AboutRow>
                                {accountUrl && (
                                    <AboutRow label="Account">
                                        <MuiLink component={Link} href={accountUrl} underline="hover">
                                            {student.active ? 'Active' : 'Deactivated'} · manage account
                                        </MuiLink>
                                    </AboutRow>
                                )}
                            </AboutList>
                        ),
                    },
                    { value: 'enrollments', label: 'Enrollment History', content: <EnrollmentHistoryTable enrollments={enrollments} /> },
                    { value: 'log', label: 'Attendance Log', content: <StudentAttendanceLog list={attendanceLog} studentName={student.name} /> },
                    ...(analytics ? [{ value: 'analytics', label: 'Analytics', content: <Analytics analytics={analytics} studentId={student.id} /> }] : []),
                ]}
            />
        </>
    );
}
