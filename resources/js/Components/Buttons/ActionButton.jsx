import { loadingProps } from '@/Components/Buttons/buttonLoading';
import { Link, router } from '@inertiajs/react';
import Button from '@mui/material/Button';
import { alpha } from '@mui/material/styles';

/**
 * Small tinted button for table rows and cards (View, Edit, Delete, Analytics...).
 * color: primary | secondary | success | warning | error | info. Pass `href` for an Inertia link.
 */
export default function ActionButton({ color = 'primary', href, method, icon, children, sx, loading, loadingText, disabled, ...props }) {
    // GET links are Inertia links; other methods send the request on click.
    const linkProps = !href ? {} : !method || method === 'get' ? { component: Link, href } : { onClick: () => router.visit(href, { method }) };

    return (
        <Button
            size="small"
            sx={[
                (theme) => ({
                    minWidth: 0,
                    px: 1.5,
                    py: 0.5,
                    fontSize: '0.75rem',
                    whiteSpace: 'nowrap',
                    color: theme.palette.mode === 'dark' ? theme.palette[color].light : theme.palette[color].dark,
                    backgroundColor: alpha(theme.palette[color].main, theme.palette.mode === 'dark' ? 0.2 : 0.1),
                    '&:hover': { backgroundColor: alpha(theme.palette[color].main, theme.palette.mode === 'dark' ? 0.3 : 0.2) },
                }),
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
            {...linkProps}
            {...props}
            {...loadingProps({ loading, loadingText, children, startIcon: icon, disabled })}
        />
    );
}
