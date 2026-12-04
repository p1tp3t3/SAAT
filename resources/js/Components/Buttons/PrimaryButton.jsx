import { loadingProps } from '@/Components/Buttons/buttonLoading';
import { Link, router } from '@inertiajs/react';
import Button from '@mui/material/Button';

/**
 * Main action (blue, filled). Pass `href` to render an Inertia link styled as a button.
 * loading: shows a spinner and disables the button (loadingText replaces the label meanwhile).
 */
export default function PrimaryButton({ href, method, children, loading, loadingText, startIcon, disabled, ...props }) {
    // GET links are Inertia links; other methods send the request on click.
    const linkProps = !href ? {} : !method || method === 'get' ? { component: Link, href } : { onClick: () => router.visit(href, { method }) };

    return <Button variant="contained" color="primary" {...linkProps} {...props} {...loadingProps({ loading, loadingText, children, startIcon, disabled })} />;
}
