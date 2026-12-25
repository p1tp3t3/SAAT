import UpcomingActivityCard from '@/Components/Cards/UpcomingActivityCard';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import ScanFrame from '@/Components/Others/ScanFrame';
import useQrCheckIn from '@/Hooks/useQrCheckIn';
import useQrScanner from '@/Hooks/useQrScanner';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * QR scanner: the camera (one stream, any screen size) and the activities open now.
 * A scanned activity QR checks the student in right here (useQrCheckIn: location, server check, photo);
 * when it does not go through, the camera starts again for another scan.
 */
export default function Scanner({ activities, maxGpsAccuracy }) {
    const checkIn = useQrCheckIn({ activities, maxGpsAccuracy, onFinish: (recorded) => !recorded && startScanner() });
    const [videoRef, status, startScanner, stopScanner, found] = useQrScanner({
        autoStart: true,
        onDetect: (value) => {
            // the camera is freed for the photo
            stopScanner();
            checkIn.start(value);
        },
    });

    return (
        <>
            <PageMeta title="Scanner" heading="QR Scanner" subtitle="Point your camera at an activity's QR code" />
            <Box sx={{ pb: { xs: 12, md: 0 }, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: '2fr 1fr' }, alignItems: 'start' }}>
                {/* the camera, no title bar */}
                <Paper sx={{ overflow: 'hidden', boxShadow: 2 }}>
                    <Box sx={{ position: 'relative', overflow: 'hidden', height: { xs: 360, md: 440 }, bgcolor: 'black' }}>
                        <Box
                            component="video"
                            ref={videoRef}
                            autoPlay
                            playsInline
                            muted
                            sx={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }}
                        />
                        <ScanFrame size={{ xs: 220, md: 280 }} found={found} />
                    </Box>
                    <Typography variant="body2" align="center" role="status" sx={{ px: 3, py: 1.5, color: 'text.secondary' }}>
                        {status}
                    </Typography>
                </Paper>

                {/* the activity happening now (or next) as a hero, the others below it; not on phones (the camera alone) */}
                <UpcomingActivityCard
                    activities={activities}
                    limit={activities.length}
                    title="Active Activities"
                    empty="No active activities at the moment."
                    sx={{ height: 'auto', display: { xs: 'none', lg: 'flex' } }}
                />
            </Box>
            {checkIn.dialogs}
            <BottomNav active="scanner" hideFrom="lg" />
        </>
    );
}
