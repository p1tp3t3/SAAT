import CircularProgress from '@mui/material/CircularProgress';

/**
 * Shared "loading" behaviour for the SAAT buttons: while `loading` is true the button is
 * disabled, shows a spinner in place of its icon and (optionally) `loadingText` instead of its label.
 */
export function loadingProps({ loading = false, loadingText, children, startIcon, disabled }) {
    return {
        disabled: Boolean(disabled || loading),
        startIcon: loading ? <CircularProgress size={16} color="inherit" thickness={5} /> : startIcon,
        children: loading && loadingText ? loadingText : children,
        'aria-busy': loading || undefined,
    };
}
