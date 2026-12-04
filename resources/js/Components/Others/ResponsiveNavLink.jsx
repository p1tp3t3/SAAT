import { Link, router } from '@inertiajs/react';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';

/**
 * Navigation link in the mobile menu; the current page is highlighted.
 * With method="post" (e.g. Log Out) it is a button that sends the request.
 */
export default function ResponsiveNavLink({ active = false, href, method, children, ...props }) {
    const isLink = !method || method === 'get';
    const target = isLink ? { component: Link, href } : { onClick: () => router.visit(href, { method }) };

    return (
        <ListItemButton {...target} selected={active} sx={{ width: '100%', borderLeft: 4, borderColor: active ? 'primary.main' : 'transparent' }} {...props}>
            <ListItemText primary={children} />
        </ListItemButton>
    );
}
