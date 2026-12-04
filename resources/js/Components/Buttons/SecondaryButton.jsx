import { loadingProps } from '@/Components/Buttons/buttonLoading';
import { Link } from '@inertiajs/react';
import Button from '@mui/material/Button';

/**
 * Neutral action (outlined): Cancel, Back, Close. Pass `href` to render an Inertia link.
 */
export default function SecondaryButton({ href, type = 'button', children, sx, loading, loadingText, startIcon, disabled, ...props }) {
    const linkProps = href ? { component: Link, href } : { type };

    return (
        <Button
            variant="outlined"
            color="inherit"
            sx={[
                (theme) => ({
                    borderColor: theme.palette.mode === 'dark' ? theme.palette.grey[600] : theme.palette.grey[300],
                    color: theme.palette.mode === 'dark' ? theme.palette.grey[200] : theme.palette.grey[700],
                    backgroundColor: theme.palette.background.paper,
                }),
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
            {...linkProps}
            {...props}
            {...loadingProps({ loading, loadingText, children, startIcon, disabled })}
        />
    );
}
