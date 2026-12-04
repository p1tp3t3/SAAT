import Dialog from '@mui/material/Dialog';

const widths = { sm: 'xs', md: 'sm', lg: 'sm', xl: 'sm', '2xl': 'sm', '3xl': 'md', '4xl': 'md' };

/**
 * Plain dialog (no header/footer layout): the caller lays out the content.
 * maxWidth uses the Breeze names (sm ... 4xl).
 */
export default function Modal({ children, show = false, maxWidth = '2xl', closeable = true, onClose = () => {} }) {
    return (
        <Dialog open={Boolean(show)} onClose={() => closeable && onClose()} maxWidth={widths[maxWidth] ?? 'sm'} fullWidth>
            {children}
        </Dialog>
    );
}
