import DangerButton from '@/Components/Buttons/DangerButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Dialog from '@mui/material/Dialog';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useRef } from 'react';

/**
 * "Are you sure?" dialog: an icon, the title and the message, centered, then Cancel and the confirm button.
 * tone="danger" (red, default) or "primary". onConfirm runs when the confirm button is pressed; `busy` disables
 * the buttons. onExited runs once it has finished closing (ConfirmProvider clears its content only then).
 * While it fades out it keeps showing what it showed when open, even if the page has already cleared the row the
 * text came from (no empty or red flash after confirming).
 */
export default function ConfirmDialog({ open, title, children, confirmLabel = 'Confirm', cancelLabel = 'Cancel', onConfirm, onClose, onExited, busy = false, tone = 'danger' }) {
    // what was on screen while open: shown unchanged during the closing animation
    const shown = useRef(null);
    if (open) {
        shown.current = { title, children, confirmLabel, cancelLabel, tone };
    }
    ({ title, children, confirmLabel, cancelLabel, tone } = shown.current ?? { title, children, confirmLabel, cancelLabel, tone });

    const ConfirmButton = tone === 'danger' ? DangerButton : PrimaryButton;
    const color = tone === 'danger' ? 'error' : 'primary';

    return (
        <Dialog
            open={Boolean(open)}
            onClose={busy ? undefined : onClose}
            maxWidth="xs"
            fullWidth
            aria-labelledby="confirmDialogTitle"
            aria-describedby="confirmDialogMessage"
            slotProps={{ paper: { sx: { borderRadius: '12px', p: { xs: 3, sm: 3.5 }, textAlign: 'center' } }, transition: { onExited } }}
        >
            <Box
                sx={(theme) => ({
                    mx: 'auto',
                    mb: 2,
                    width: 52,
                    height: 52,
                    borderRadius: '50%',
                    display: 'grid',
                    placeItems: 'center',
                    color: `${color}.main`,
                    bgcolor: alpha(theme.palette[color].main, 0.12),
                })}
            >
                <Icon name={tone === 'danger' ? 'warning' : 'info'} className="h-6 w-6" />
            </Box>

            <Typography id="confirmDialogTitle" component="h2" sx={{ fontWeight: 700, fontSize: '1.125rem' }}>
                {title}
            </Typography>
            {children && (
                <Typography id="confirmDialogMessage" component="div" variant="body2" sx={{ mt: 1, color: 'text.secondary', lineHeight: 1.6 }}>
                    {children}
                </Typography>
            )}

            <Box sx={{ mt: 3, display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 1.5, '& .MuiButton-root': { width: '100%' } }}>
                <SecondaryButton onClick={onClose} disabled={busy}>
                    {cancelLabel}
                </SecondaryButton>
                <ConfirmButton onClick={onConfirm} loading={busy}>
                    {confirmLabel}
                </ConfirmButton>
            </Box>
        </Dialog>
    );
}
