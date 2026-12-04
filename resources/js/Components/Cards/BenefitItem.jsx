import Icon from '@/Components/Others/Icon';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/**
 * Landing-page benefit: title and text. With an icon, the icon sits on the left; without one, it is a card with a
 * blue bar down its left edge.
 */
export default function BenefitItem({ icon, title, text }) {
    const content = (
        <Box>
            <Typography component="h3" sx={{ fontWeight: 600, fontSize: '1.05rem' }}>
                {title}
            </Typography>
            <Typography variant="body2" sx={{ mt: 1, color: 'text.secondary', lineHeight: 1.7 }}>
                {text}
            </Typography>
        </Box>
    );

    if (!icon) {
        return (
            <Paper
                variant="outlined"
                sx={{
                    p: 3,
                    height: '100%',
                    borderRadius: '10px',
                    borderLeft: 4,
                    borderLeftColor: 'primary.main',
                    transition: 'box-shadow .2s, transform .2s',
                    '&:hover': { boxShadow: 4, transform: 'translateY(-2px)' },
                }}
            >
                {content}
            </Paper>
        );
    }

    return (
        <Box sx={{ display: 'flex', alignItems: 'flex-start', gap: 2 }}>
            <Avatar variant="rounded" sx={{ width: 48, height: 48, flexShrink: 0, bgcolor: 'primary.main', color: 'primary.contrastText' }}>
                <Icon name={icon} className="h-6 w-6" />
            </Avatar>
            {content}
        </Box>
    );
}
