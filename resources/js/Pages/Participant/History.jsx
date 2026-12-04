import AttendanceHistoryTable from '@/Components/Lists/AttendanceHistoryTable';
import StatCard from '@/Components/Cards/StatCard';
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
                <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'minmax(0, 1fr)', sm: 'repeat(3, minmax(0, 1fr))' } }}>
                    <StatCard label="Attended" value={history.length} icon="checkCircle" description="Activities you checked in to" />
                </Box>
                <AttendanceHistoryTable list={history} />
            </Box>
            <BottomNav active="history" hideFrom="lg" />
        </>
    );
}
