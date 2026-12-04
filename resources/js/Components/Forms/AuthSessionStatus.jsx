import Alert from '@mui/material/Alert';

/**
 * Status message from the auth screens (e.g. "A reset link has been sent").
 */
export default function AuthSessionStatus({ status, sx }) {
    if (!status) {
        return null;
    }

    return (
        <Alert severity="success" sx={sx}>
            {status}
        </Alert>
    );
}
