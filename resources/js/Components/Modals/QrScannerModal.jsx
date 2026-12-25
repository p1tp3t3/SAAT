import ScannerCard from '@/Components/Cards/ScannerCard';
import Icon from '@/Components/Others/Icon';
import useQrScanner, { followScannedUrl } from '@/Hooks/useQrScanner';
import Box from '@mui/material/Box';
import Dialog from '@mui/material/Dialog';
import IconButton from '@mui/material/IconButton';
import Typography from '@mui/material/Typography';
import { useCallback, useEffect } from 'react';

/**
 * Camera dialog that reads an activity QR code. By default it opens the scanned link (student home page);
 * onDetect(value) handles the scan instead. Only the X closes it (not a click outside).
 */
export default function QrScannerModal({ open, onClose, onDetect = followScannedUrl }) {
    const [videoRef, status, startScanner, stopScanner, found] = useQrScanner({ onDetect });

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
        <Dialog
            open={open}
            onClose={(event, reason) => reason !== 'backdropClick' && close()}
            maxWidth="xs"
            fullWidth
            slotProps={{ paper: { sx: { borderRadius: '5px', bgcolor: 'background.paper', backgroundImage: 'none', overflow: 'hidden' } } }}
        >
            <Box
                sx={{
                    px: 2,
                    py: 1.5,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    color: 'text.primary',
                    borderBottom: 1,
                    borderColor: 'divider',
                }}
            >
                <Typography sx={{ fontWeight: 600 }}>Scan QR Code</Typography>
                <IconButton size="small" onClick={close} aria-label="Close" sx={{ color: 'text.primary', bgcolor: 'action.hover', '&:hover': { bgcolor: 'action.selected' } }}>
                    <Icon name="x" className="h-5 w-5" />
                </IconButton>
            </Box>
            <ScannerCard videoRef={attachVideo} status={status} height={420} frame={240} found={found} hint="Point camera at venue QR" />
        </Dialog>
    );
}
