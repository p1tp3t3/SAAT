import AttendanceHistoryTable from '@/Components/Lists/AttendanceHistoryTable';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * Attendance History: every activity the participant attended, newest first.
 */
export default function History({ history }) {
    return (
        <>
            <PageMeta title="Attendance History" heading="Attendance History" subtitle="Every activity you attended" />
            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                <AttendanceHistoryTable list={history} />
            </Box>
            <BottomNav active="history" hideFrom="lg" />
        </>
    );
}
