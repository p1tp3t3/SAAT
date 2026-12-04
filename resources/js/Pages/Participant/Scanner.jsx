import SectionCard from '@/Components/Cards/SectionCard';
import ActivityLinkList from '@/Components/Lists/ActivityLinkList';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import useQrCheckIn from '@/Hooks/useQrCheckIn';
import useQrScanner from '@/Hooks/useQrScanner';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/**
 * QR scanner: the camera (one stream, any screen size) and the activities open now.
 * A scanned activity QR checks the student in right here (useQrCheckIn: location, server check, photo);
 * when it does not go through, the camera starts again for another scan.
 */
export default function Scanner({ activities, maxGpsAccuracy }) {
    const checkIn = useQrCheckIn({ activities, maxGpsAccuracy, onFinish: (recorded) => !recorded && startScanner() });
    const [videoRef, status, startScanner, stopScanner] = useQrScanner({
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
                <SectionCard title="Camera" padded={false}>
                    <Box sx={{ position: 'relative', overflow: 'hidden', height: { xs: 360, md: 440 }, bgcolor: 'black' }}>
                        <Box
                            component="video"
                            ref={videoRef}
                            autoPlay
                            playsInline
                            muted
                            sx={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }}
                        />
                        <Box sx={{ pointerEvents: 'none', position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                            <Box
                                sx={{
                                    width: { xs: 220, md: 280 },
                                    height: { xs: 220, md: 280 },
                                    borderRadius: 3,
                                    border: '3px solid #60a5fa',
                                    boxShadow: '0 0 0 9999px rgba(0,0,0,0.4)',
                                }}
                            />
                        </Box>
                    </Box>
                    <Typography variant="body2" align="center" role="status" sx={{ px: 3, py: 1.5, color: 'text.secondary' }}>
                        {status}
                    </Typography>
                </SectionCard>

                <SectionCard title="Active Activities" subtitle={`${activities.length} available`}>
                    <ActivityLinkList
                        list={activities}
                        detail={(activity) => activity.start_time}
                        hrefFor={(activity) => route('participant.activities.show', activity.id)}
                        empty="No active activities at the moment."
                    />
                </SectionCard>
            </Box>
            {checkIn.dialogs}
            <BottomNav active="scanner" hideFrom="lg" />
        </>
    );
}
