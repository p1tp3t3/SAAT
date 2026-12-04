import ScannerCard from '@/Components/Cards/ScannerCard';
import useQrScanner, { followScannedUrl } from '@/Hooks/useQrScanner';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Dialog from '@mui/material/Dialog';
import Typography from '@mui/material/Typography';
import { useCallback, useEffect } from 'react';

/**
 * Camera dialog that reads an activity QR code. By default it opens the scanned link (participant home page);
 * onDetect(value) handles the scan instead.
 */
export default function QrScannerModal({ open, onClose, onDetect = followScannedUrl }) {
    const [videoRef, status, startScanner, stopScanner] = useQrScanner({ onDetect });

    // The dialog mounts its content after opening: start once the <video> is there.
    const attachVideo = useCallback(
        (node) => {
            videoRef.current = node;
            if (node) {
                startScanner();
            }
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );

    useEffect(() => {
        if (!open) {
            stopScanner();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const close = () => {
        stopScanner();
        onClose();
    };

    return (
        <Dialog open={open} onClose={close} maxWidth="xs" fullWidth slotProps={{ paper: { sx: { borderRadius: '5px', bgcolor: '#0f172a', overflow: 'hidden' } } }}>
            <Box
                sx={{
                    px: 2,
                    py: 1.5,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    color: 'common.white',
                    borderBottom: '1px solid rgba(255,255,255,0.1)',
                }}
            >
                <Typography sx={{ fontWeight: 600 }}>Scan QR Code</Typography>
                <Button size="small" onClick={close} sx={{ color: 'common.white', bgcolor: 'rgba(255,255,255,0.1)', borderRadius: 99 }}>
                    Close
                </Button>
            </Box>
            <ScannerCard videoRef={attachVideo} status={status} height={420} frame={240} hint="Point camera at venue QR" />
        </Dialog>
    );
}
