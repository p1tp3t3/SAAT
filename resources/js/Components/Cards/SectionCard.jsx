import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * White card with a title bar (title, optional subtitle and action) like the dashboard sections.
 * `padded={false}` leaves the body without padding (lists, tables).
 */
export default function SectionCard({ title, subtitle, action, padded = true, children, sx }) {
    return (
        <Paper sx={[{ overflow: 'hidden', boxShadow: 2 }, ...(Array.isArray(sx) ? sx : [sx])]}>
            <Box
                sx={{
                    px: 3,
                    py: 1.5,
                    minHeight: 60,
                    borderBottom: 1,
                    borderColor: 'divider',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 1.5,
                    flexWrap: 'wrap',
                }}
            >
                <Box sx={{ minWidth: 0 }}>
                    <Typography variant="h6" component="h2" sx={{ fontWeight: 600, fontSize: '1rem' }}>
                        {title}
                    </Typography>
                    {subtitle && (
                        <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                            {subtitle}
                        </Typography>
                    )}
                </Box>
                {action}
            </Box>
            {padded ? <Box sx={{ p: { xs: 2, md: 3 } }}>{children}</Box> : children}
        </Paper>
    );
}
