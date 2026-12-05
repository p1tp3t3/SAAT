import StudentAttendanceLog from '@/Components/Lists/StudentAttendanceLog';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * Attendance History: every activity the participant attended, newest first, one line per activity (an activity of
 * several days opens to each day), each check-in with where it was made. The same list staff see on the student's
 * profile (App\Support\AttendanceLog).
 */
export default function History({ history }) {
    return (
        <>
            <PageMeta title="Attendance History" heading="Attendance History" subtitle="Every activity you attended" />
            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                <StudentAttendanceLog
                    list={history}
                    title="Your Check-ins"
                    studentName="You"
                    activityHref={(record) => route('participant.activities.show', record.activity_key)}
                    emptyText="You have not attended an activity yet."
                />
            </Box>
            <BottomNav active="history" hideFrom="lg" />
        </>
    );
}
