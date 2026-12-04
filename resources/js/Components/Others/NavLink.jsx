import { Link } from '@inertiajs/react';
import Button from '@mui/material/Button';

/**
 * Top-bar navigation link; the current page is underlined.
 */
export default function NavLink({ active = false, href, children, ...props }) {
    return (
        <Button
            component={Link}
            href={href}
            color="inherit"
            sx={{
                alignSelf: 'stretch',
                borderRadius: 0,
                px: 1.5,
                fontWeight: 500,
                borderBottom: 2,
                borderColor: active ? 'primary.main' : 'transparent',
                color: active ? 'text.primary' : 'text.secondary',
            }}
            {...props}
        >
            {children}
        </Button>
    );
}
