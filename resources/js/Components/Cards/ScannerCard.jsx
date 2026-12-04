import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * Camera view with a QR frame. videoRef comes from useQrScanner; status is its message.
 * title / subtitle: the blue header; frame: size of the guide square in px; footer: extra content under the status.
 */
export default function ScannerCard({ videoRef, status, title, subtitle, frame = 256, height = 384, hint, footer }) {
    return (
        <Paper sx={{ overflow: 'hidden', borderRadius: '5px', bgcolor: '#0f172a', color: 'common.white', boxShadow: 8 }}>
            {title && (
                <Box sx={{ px: 3, py: 2.5, bgcolor: '#2563eb' }}>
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
                <Box sx={{ pointerEvents: 'none', position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                    <Box sx={{ width: frame, height: frame, borderRadius: 4, border: '4px solid #60a5fa', boxShadow: '0 0 0 9999px rgba(0,0,0,0.45)' }} />
                </Box>
                {hint && (
                    <Box
                        sx={{
                            position: 'absolute',
                            bottom: 16,
                            left: '50%',
                            transform: 'translateX(-50%)',
                            px: 1.5,
                            py: 0.5,
                            borderRadius: 99,
                            bgcolor: 'rgba(0,0,0,0.5)',
                            fontSize: '0.75rem',
                            whiteSpace: 'nowrap',
                        }}
                    >
                        {hint}
                    </Box>
                )}
            </Box>
            <Typography variant="body2" align="center" sx={{ px: 3, py: 2, color: 'grey.300' }} role="status">
                {status}
            </Typography>
            {footer}
        </Paper>
    );
}
