import Icon from '@/Components/Others/Icon';
import Avatar from '@mui/material/Avatar';
import Dialog from '@mui/material/Dialog';
import DialogContent from '@mui/material/DialogContent';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/**
 * Brief "Location check failed" message. message: text, or null when hidden.
 */
export default function LocationFailedDialog({ message }) {
    return (
        <Dialog open={Boolean(message)} maxWidth="xs" fullWidth>
            <DialogContent sx={{ textAlign: 'center', p: 3 }}>
                <Avatar sx={(theme) => ({ mx: 'auto', mb: 1.5, width: 56, height: 56, bgcolor: alpha(theme.palette.error.main, 0.15), color: 'error.main' })}>
                    <Icon name="xCircle" className="h-8 w-8" />
                </Avatar>
                <Typography sx={{ fontWeight: 700 }} variant="h6">
                    Location check failed
                </Typography>
                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 1 }}>
                    {message}
                </Typography>
            </DialogContent>
        </Dialog>
    );
}
