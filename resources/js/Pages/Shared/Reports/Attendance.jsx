import StatCard from '@/Components/Cards/StatCard';
import AttendanceReportFilters from '@/Components/Forms/AttendanceReportFilters';
import AttendanceReportTable from '@/Components/Lists/AttendanceReportTable';
import PhotoModal from '@/Components/Modals/PhotoModal';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import ReportTabs from '@/Components/Others/ReportTabs';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import { useState } from 'react';

export default function Attendance({ attendances, activities, programs, summary, filters, isAdmin }) {
    const [photo, setPhoto] = useState(null);

    return (
        <>
            <PageMeta title="Reports - Attendance" />
            <PageHeader title="Reports" subtitle={`Attendance records for ${isAdmin ? 'all activities' : 'your activities'}`} />
            <ReportTabs />

            <Stack spacing={3}>
                <AttendanceReportFilters filters={filters} activities={activities} programs={programs} />

                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                    <StatCard label="Total" value={summary.total_attendance} icon="checkCircle" description="Attendances in this range" />
                    <StatCard label="Present" value={summary.present} icon="check" description="Checked in on time" />
                    <StatCard label="Absent" value={summary.absent} icon="x" description="Expected but did not attend" />
                    <StatCard label="Rate" value={pct(summary.attendance_rate)} icon="chart" description="Expected participants who attended" />
                </Box>

                <AttendanceReportTable list={attendances} onPhoto={setPhoto} empty="No attendance records found for this scope." />
            </Stack>

            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
        </>
    );
}
