import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * Small card: a title, a line of text and an action (button or link) underneath.
 */
export default function ActionCard({ title, description, action }) {
    return (
        <Paper sx={{ p: 3, boxShadow: 3, height: '100%', display: 'flex', flexDirection: 'column', alignItems: 'flex-start' }}>
            <Typography sx={{ fontWeight: 700, fontSize: '1rem' }} variant="h6">
                {title}
            </Typography>
            <Typography variant="body2" sx={{ color: 'text.secondary', mt: 1, mb: 2, flexGrow: 1 }}>
                {description}
            </Typography>
            {action}
        </Paper>
    );
}
