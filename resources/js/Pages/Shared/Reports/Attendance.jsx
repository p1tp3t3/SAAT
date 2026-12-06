import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import AttendanceReportTable from '@/Components/Lists/AttendanceReportTable';
import PhotoModal from '@/Components/Modals/PhotoModal';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import { useState } from 'react';

export default function Attendance({ attendances, activities, programs, summary, filters, isAdmin, ...term }) {
    const [photo, setPhoto] = useState(null);

    return (
        <>
            <PageMeta title="Reports - Attendance" />
            <PageHeader title="Reports - Attendance" subtitle={`Attendance records for ${isAdmin ? 'all activities' : 'your activities'}`} />

            <Stack spacing={3}>
                <ReportFilterBar
                    {...term}
                    activities={activities}
                    selectedActivity={filters.activity_id ?? null}
                    programs={programs}
                    selectedProgram={filters.program_id ?? null}
                />

                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(5, minmax(0, 1fr))' } }}>
                    <StatCard label="Total" value={summary.total_attendance} icon="checkCircle" description="Attendances in this range" />
                    <StatCard label="Attended" value={summary.present} icon="check" description="Checked in (on time or late)" />
                    <StatCard label="Late" value={summary.late ?? 0} icon="clock" description="Timed in more than 15 minutes after the start" />
                    <StatCard label="Absent" value={summary.absent} icon="x" description="Expected but did not attend" />
                    <StatCard label="Rate" value={pct(summary.attendance_rate)} icon="chart" description="Expected participants who attended" />
                </Box>

                <AttendanceReportTable list={attendances} onPhoto={setPhoto} empty="No attendance records found for this scope." />
            </Stack>

            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
        </>
    );
}
