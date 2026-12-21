import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import { AboutList, AboutRow, EnrollmentHistoryTable, ProfileHeader, ProfileTabs } from '@/Components/Cards/ProfileSections';
import RollingAverageAnalysis from '@/Components/Cards/RollingAverageAnalysis';
import StatCard from '@/Components/Cards/StatCard';
import EnrollmentHistory from '@/Components/Lists/EnrollmentHistory';
import FlashMessages from '@/Components/Others/FlashMessages';
import StudentAttendanceLog from '@/Components/Lists/StudentAttendanceLog';
import StudentDaysTable from '@/Components/Lists/StudentDaysTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pct } from '@/utils/format';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** Where "Back" goes: the list the viewer came from (users / participants / students). */
function backHref(user) {
    if (user.is_admin) return route('admin.users.index', { role: 'Participant' });
    if (user.is_organizer) return route('admin.participants.index');
    return route('program-head.students');
}

/** Analytics: attendance numbers (clicking one lists the days it counts), and the rolling average analysis. */
function Analytics({ analytics, studentId }) {
    const { stats, days, analysis, analysisWindow } = analytics;
    const [view, setView] = useState(null);
    const cards = [
        { key: 'eligible', label: 'Eligible Activities', value: stats.eligible, icon: 'calendar', description: 'Ended activities open to the student (each day counts)' },
        { key: 'attended', label: 'Attended', value: stats.attended, icon: 'checkCircle', description: 'Checked in (on time or late)' },
        { key: 'missed', label: 'Missed', value: stats.missed, icon: 'x', description: 'Eligible but did not check in' },
        { key: 'rate', label: 'Attendance Rate', value: pct(stats.attendance_rate), icon: 'chart', description: 'Attended out of eligible' },
    ];
    const only = { attended: (day) => day.status !== 'absent', missed: (day) => day.status === 'absent' }[view];

    return (
        <>
            {/* the student's report: their attendance and rolling average analysis, as a PDF */}
            <Box sx={{ mb: 2, display: 'flex', justifyContent: 'flex-end' }}>
                <GenerateReportButton href={route('reports.student.pdf', studentId)} />
            </Box>
            <Box sx={{ mb: 4, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                {cards.map(({ key, ...card }) => (
                    <StatCard key={key} {...card} selected={view === key} onClick={() => setView(view === key ? null : key)} />
                ))}
            </Box>

            {view && (
                <StudentDaysTable
                    key={view}
                    list={only ? days.filter(only) : days}
                    title={cards.find((card) => card.key === view).label}
                    action={
                        <Button size="small" onClick={() => setView(null)}>
                            Close
                        </Button>
                    }
                    sx={{ mb: 4 }}
                />
            )}

            <RollingAverageAnalysis analysis={analysis} window={analysisWindow} sx={{ mb: 4 }} />
        </>
    );
}

/**
 * A student's profile (StudentProfileController), read-only, in tabs: About, Enrollment History, Attendance Log and,
 * for activity organizers and program heads, Analytics (their attendance and rolling average). The same design as
 * My Profile (ProfileSections). ?tab=enrollments / ?tab=log / ?tab=analytics opens that tab.
 */
export default function Profile({ student, enrollments, attendanceLog = null, analytics = null, manageEnrollments = null }) {
    const { auth } = usePage().props;

    return (
        <>
            <PageMeta title={`${student.name} - Profile`} />
            <PageHeader title="Student Profile" subtitle="Their details, enrollment and attendance" action={<BackButton href={backHref(auth.user)} />} />

            <FlashMessages keys={['success']} />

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
                            </AboutList>
                        ),
                    },
                    {
                        value: 'enrollments',
                        label: 'Enrollment History',
                        // administrators add, change and remove enrollments; the others only see them
                        content: manageEnrollments ? <EnrollmentHistory {...manageEnrollments} /> : <EnrollmentHistoryTable enrollments={enrollments} />,
                    },
                    ...(attendanceLog ? [{ value: 'log', label: 'Attendance Log', content: <StudentAttendanceLog list={attendanceLog} studentName={student.name} /> }] : []),
                    ...(analytics ? [{ value: 'analytics', label: 'Analytics', content: <Analytics analytics={analytics} studentId={student.id} /> }] : []),
                ]}
            />
        </>
    );
}
