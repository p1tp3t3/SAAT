import { usePageMetaSlot } from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { useLayoutEffect } from 'react';

/**
 * Page title with an optional subtitle and action buttons.
 * Inside the signed-in layout it renders nothing here: the title, subtitle and actions are shown in the
 * layout's title bar instead, so the page title isn't repeated. Outside a layout it draws itself.
 */
export default function PageHeader({ title, subtitle, action, sx }) {
    const setSlot = usePageMetaSlot();

    useLayoutEffect(() => {
        if (!setSlot) {
            return undefined;
        }
        setSlot('header', { title, subtitle, action });
        return () => setSlot('header', null);
    }, [setSlot, title, subtitle, action]);

    if (setSlot) {
        return null;
    }

    return (
        <Box
            sx={[
                { mb: 4, display: 'flex', alignItems: { sm: 'center' }, justifyContent: 'space-between', gap: 2, flexDirection: { xs: 'column', sm: 'row' } },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <Box>
                <Typography sx={{ fontWeight: 700, fontSize: { xs: '1.125rem', sm: '1.25rem' } }} component="h2" variant="h4">
                    {title}
                </Typography>
                {subtitle && (
                    <Typography component="div" sx={{ color: 'text.secondary', mt: 1 }}>
                        {subtitle}
                    </Typography>
                )}
            </Box>
            {action && <Box sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap', alignItems: 'center' }}>{action}</Box>}
        </Box>
    );
}
