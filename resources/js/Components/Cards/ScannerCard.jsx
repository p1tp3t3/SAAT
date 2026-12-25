import ScanFrame from '@/Components/Others/ScanFrame';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * Camera view with a QR frame. videoRef comes from useQrScanner; status is its message.
 * title / subtitle: the blue header; frame: size of the target in px; hint: the line under the target; found: a code was read
 * (useQrScanner); footer: extra content under the status.
 */
export default function ScannerCard({ videoRef, status, title, subtitle, frame = 256, height = 384, hint, found = false, footer }) {
    return (
        <Paper sx={{ overflow: 'hidden', borderRadius: '5px', bgcolor: 'background.paper', color: 'text.primary', boxShadow: 8 }}>
            {title && (
                <Box sx={{ px: 3, py: 2.5, bgcolor: '#2563eb', color: 'common.white' }}>
                    <Typography sx={{ fontWeight: 700 }} variant="h6">
                        {title}
                    </Typography>
                    {subtitle && (
                        <Typography variant="body2" sx={{ mt: 0.5, color: 'rgba(219,234,254,1)' }}>
                            {subtitle}
                        </Typography>
                    )}
                </Box>
            )}
            <Box sx={{ position: 'relative', height, display: 'flex', alignItems: 'center', justifyContent: 'center', bgcolor: 'black' }}>
                <Box component="video" ref={videoRef} autoPlay playsInline muted sx={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }} />
                <ScanFrame size={frame} found={found} hint={hint} />
            </Box>
            <Typography variant="body2" align="center" sx={{ px: 3, py: 2, color: 'text.secondary' }} role="status">
                {status}
            </Typography>
            {footer}
        </Paper>
    );
}
