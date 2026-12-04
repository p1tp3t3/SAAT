import Icon from '@/Components/Others/Icon';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/**
 * Landing-page feature: a title and a short text, with an icon (optional) or a short blue accent above the title
 * that stretches when the card is hovered.
 */
export default function FeatureCard({ icon, title, text }) {
    return (
        <Paper
            variant="outlined"
            sx={{
                p: 3.5,
                height: '100%',
                borderRadius: '10px',
                transition: 'border-color .2s, box-shadow .2s',
                '&:hover': { borderColor: 'primary.main', boxShadow: 4 },
                '&:hover .feature-accent': { width: 56 },
            }}
        >
            {icon ? (
                <Avatar variant="rounded" sx={(theme) => ({ mb: 2, width: 44, height: 44, bgcolor: alpha(theme.palette.primary.main, 0.12), color: 'primary.main' })}>
                    <Icon name={icon} className="h-5 w-5" />
                </Avatar>
            ) : (
                <Box className="feature-accent" sx={{ mb: 2, width: 32, height: 4, borderRadius: 2, bgcolor: 'primary.main', transition: 'width .25s ease' }} />
            )}
            <Typography component="h3" sx={{ mb: 1, fontWeight: 600, fontSize: '1.05rem' }}>
                {title}
            </Typography>
            <Typography variant="body2" sx={{ color: 'text.secondary', lineHeight: 1.7 }}>
                {text}
            </Typography>
        </Paper>
    );
}
