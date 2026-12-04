import Reveal from '@/Components/Others/Reveal';
import Box from '@mui/material/Box';
import Container from '@mui/material/Container';
import Typography from '@mui/material/Typography';

/**
 * A full-width landing-page band: centered title and subtitle (fading in when scrolled to), then the content.
 * tone: 'paper' (white) | 'default' (light grey) | 'primary' (blue, white text).
 */
export default function LandingSection({ id, title, subtitle, tone = 'paper', children }) {
    const blue = tone === 'primary';

    return (
        <Box
            component="section"
            id={id}
            sx={{ py: { xs: 8, md: 10 }, bgcolor: blue ? 'primary.main' : `background.${tone}`, color: blue ? 'primary.contrastText' : 'text.primary' }}
        >
            <Container maxWidth="lg">
                {(title || subtitle) && (
                    <Reveal sx={{ mb: children ? 8 : 0, textAlign: 'center' }}>
                        {title && (
                            <Typography component="h2" sx={{ mb: 2, fontWeight: 700, fontSize: { xs: '1.5rem', sm: '1.75rem' } }}>
                                {title}
                            </Typography>
                        )}
                        {subtitle && <Typography sx={{ fontSize: '1.05rem', color: blue ? 'rgba(255,255,255,0.85)' : 'text.secondary' }}>{subtitle}</Typography>}
                    </Reveal>
                )}
                {children}
            </Container>
        </Box>
    );
}
