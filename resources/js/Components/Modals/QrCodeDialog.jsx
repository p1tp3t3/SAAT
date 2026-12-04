import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import QrCode, { downloadQrPng } from '@/Components/Others/QrCode';
import Button from '@mui/material/Button';
import Box from '@mui/material/Box';

/**
 * A large QR code to show on a screen or print, and download as a PNG. value: what the QR holds (its code is never shown as text);
 * caption: the line under the code in the PNG (e.g. the day it is for).
 */
export default function QrCodeDialog({ open, onClose, value, title = 'Attendance QR Code', caption }) {
    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" dismissible labelledBy="qrCodeDialogTitle">
            <ModalHeader id="qrCodeDialogTitle" title={title} onClose={onClose} />
            <ModalBody>
                <Box sx={{ display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 2 }}>
                    <Box sx={{ p: 2, bgcolor: '#ffffff', borderRadius: '5px', border: 1, borderColor: 'divider' }}>
                        <QrCode value={value} size={420} title={title} />
                    </Box>
                    <Button
                        variant="contained"
                        onClick={() => downloadQrPng(value, { title, ...(caption ? { caption } : {}) })}
                        disabled={!value}
                        startIcon={<Icon name="download" className="h-4 w-4" />}
                    >
                        Download QR Code
                    </Button>
                </Box>
            </ModalBody>
        </DialogShell>
    );
}
