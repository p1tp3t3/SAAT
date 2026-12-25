import PageMeta from '@/Components/Others/PageMeta';
import ActivityLocationCard from '@/Components/Cards/ActivityLocationCard';
import StatCard from '@/Components/Cards/StatCard';
import UpcomingActivityCard from '@/Components/Cards/UpcomingActivityCard';
import QrScannerModal from '@/Components/Modals/QrScannerModal';
import BottomNav from '@/Components/Others/BottomNav';
import useQrCheckIn from '@/Hooks/useQrCheckIn';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import { useTheme } from '@mui/material/styles';
import useMediaQuery from '@mui/material/useMediaQuery';
import { useState } from 'react';

/**
 * Student dashboard, laid out like the admin one: stat tiles, then the location map beside the upcoming activity.
 */
export default function Dashboard({ activities, maxGpsAccuracy, stats }) {
    const { auth } = usePage().props;
    const [cameraOpen, setCameraOpen] = useState(false);
    // a scanned activity QR checks the student in right here
    const checkIn = useQrCheckIn({ activities, maxGpsAccuracy });
    const firstName = auth.user.name.split(' ')[0];
    // two tiles a row on a phone: "Attendance Rate" would be cut off
    const phone = useMediaQuery(useTheme().breakpoints.down('sm'), { noSsr: true });

    return (
        <>
            <PageMeta title="Dashboard" heading="Dashboard" subtitle={`Welcome back, ${firstName}`} />
            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                {/* below the attendance threshold (rolling-average pipeline) */}
                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', sm: 'repeat(3, minmax(0, 1fr))', lg: 'repeat(4, minmax(0, 1fr))' } }}>
                    <StatCard label="Attended" href={route('student.history')} value={stats.attended} icon="checkCircle" description="Activities you checked in to" />
                    <StatCard
                        label="Missed"
                        href={route('student.activities.index', { show: 'missed' })}
                        value={stats.missed}
                        icon="x"
                        description="Completed activities you did not attend"
                    />
                    <StatCard label="Upcoming" href={route('student.activities.index')} value={stats.upcoming} icon="calendar" description="Open and incoming activities for you" />
                    <StatCard
                        label={phone ? 'Attendance' : 'Attendance Rate'}
                        href={route('student.history')}
                        value={stats.rate === null ? '—' : `${stats.rate}%`}
                        icon="chart"
                        description="Share of your completed activities you attended"
                    />
                </Box>

                <Box sx={{ mt: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: '2fr 1fr' }, alignItems: 'stretch' }}>
                    <ActivityLocationCard activities={activities} maxGpsAccuracy={maxGpsAccuracy} />
                    <UpcomingActivityCard activities={activities} />
                </Box>
            </Box>

            <BottomNav active="home" onScan={() => setCameraOpen(true)} hideFrom="lg" />
            <QrScannerModal
                open={cameraOpen}
                onClose={() => setCameraOpen(false)}
                onDetect={(value) => {
                    setCameraOpen(false);
                    checkIn.start(value);
                }}
            />
            {checkIn.dialogs}
        </>
    );
}
