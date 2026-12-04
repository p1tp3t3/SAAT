import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/**
 * Preview of a captured attendance photo.
 * photo: { url, participant, activity, capture, time, title } or null when closed.
 */
export default function PhotoModal({ photo, onClose }) {
    const details = [
        ['Participant', photo?.participant],
        ['Activity', photo?.activity],
        ['Capture', photo?.capture],
        ['Attendance', photo?.time],
    ].filter(([, value]) => value);

    return (
        <DialogShell show={!!photo} onClose={onClose} maxWidth="sm" dismissible labelledBy="attendancePhotoTitle">
            <ModalHeader id="attendancePhotoTitle" title={photo?.title ?? 'Captured Attendance Photo'} onClose={onClose} />
            <ModalBody>
                {photo && (
                    <>
                        <Box
                            component="img"
                            src={photo.url}
                            alt="Captured attendance photo"
                            sx={{ display: 'block', width: '100%', maxHeight: '60vh', objectFit: 'contain', borderRadius: 2, bgcolor: 'action.hover' }}
                        />
                        <Stack spacing={0.5} sx={{ mt: 2 }}>
                            {details.map(([label, value]) => (
                                <Typography key={label} variant="body2">
                                    <strong>{label}:</strong> {value}
                                </Typography>
                            ))}
                        </Stack>
                    </>
                )}
            </ModalBody>
        </DialogShell>
    );
}

/**
 * Thumbnail button that falls back to "No photo" when the image fails to load.
 */
export function PhotoThumb({ url, alt, onOpen, size = 48 }) {
    const [failed, setFailed] = useState(false);

    if (failed) {
        return (
            <Typography sx={{ color: 'text.secondary' }} variant="caption">
                No photo
            </Typography>
        );
    }

    return (
        <ButtonBase onClick={onOpen} aria-label="View captured attendance photo" sx={{ borderRadius: 2 }}>
            <Avatar variant="rounded" src={url} alt={alt} sx={{ width: size, height: size }} slotProps={{ img: { loading: 'lazy', onError: () => setFailed(true) } }} />
        </ButtonBase>
    );
}
