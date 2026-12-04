import { usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Stack from '@mui/material/Stack';

/**
 * Success / error / info banners from the session flash (and a general error, if any).
 * `keys` limits which ones are shown.
 */
export default function FlashMessages({ keys = ['success', 'error', 'info'], sx = { mb: 3 } }) {
    const { flash = {}, errors = {} } = usePage().props;
    const severity = { success: 'success', error: 'error', info: 'info' };
    const messages = keys.filter((key) => flash[key]).map((key) => [severity[key], flash[key]]);

    if (errors.general) {
        messages.push(['error', errors.general]);
    }

    if (messages.length === 0) {
        return null;
    }

    return (
        <Stack spacing={1.5} sx={sx}>
            {messages.map(([type, text]) => (
                <Alert key={type + text} severity={type} variant="outlined" sx={{ bgcolor: 'background.paper' }}>
                    {text}
                </Alert>
            ))}
        </Stack>
    );
}
