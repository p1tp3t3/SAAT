import FormBusy from '@/Components/Forms/FormBusy';
import Box from '@mui/material/Box';
import LinearProgress from '@mui/material/LinearProgress';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * White (dark: gray) panel for page sections. Optional title row (leave the title out when the tab it is in already says it) with an action on the right.
 * padding: false when the content (a table, a list) brings its own.
 * busy: while a form inside is saving, a progress bar runs along the top and its fields are disabled.
 */
export default function ContentCard({ title, subtitle, action, children, padding = true, maxWidth, busy = false, sx, ...props }) {
    return (
        <Paper aria-busy={busy || undefined} sx={[{ position: 'relative', boxShadow: 3, overflow: 'hidden', maxWidth }, ...(Array.isArray(sx) ? sx : [sx])]} {...props}>
            {busy && <LinearProgress sx={{ position: 'absolute', insetInline: 0, top: 0, height: 3 }} />}
            {(title || subtitle || action) && (
                <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 2, px: 3, pt: 2.5, pb: padding ? 0 : 2.5 }}>
                    <Box>
                        {title && (
                            <Typography sx={{ fontWeight: 700, fontSize: '1rem' }} variant="h6">
                                {title}
                            </Typography>
                        )}
                        {subtitle && (
                            <Typography sx={{ color: 'text.secondary' }} variant="body2">
                                {subtitle}
                            </Typography>
                        )}
                    </Box>
                    {action}
                </Box>
            )}
            <FormBusy busy={busy}>{padding ? <Box sx={{ p: 3 }}>{children}</Box> : children}</FormBusy>
        </Paper>
    );
}
