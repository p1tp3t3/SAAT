import { loadingProps } from '@/Components/Buttons/buttonLoading';
import Button from '@mui/material/Button';

/**
 * Destructive action (red, filled): Delete, Remove.
 * loading: shows a spinner and disables the button (loadingText replaces the label meanwhile).
 */
export default function DangerButton({ children, loading, loadingText, startIcon, disabled, ...props }) {
    return <Button variant="contained" color="error" {...props} {...loadingProps({ loading, loadingText, children, startIcon, disabled })} />;
}
