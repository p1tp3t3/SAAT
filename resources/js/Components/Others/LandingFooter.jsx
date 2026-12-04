import BrandLogo from '@/Components/Others/BrandLogo';
import Box from '@mui/material/Box';
import Container from '@mui/material/Container';
import Divider from '@mui/material/Divider';
import Link from '@mui/material/Link';
import Typography from '@mui/material/Typography';

/**
 * Dark footer of the landing page. columns: [{ title, links: [{ label, href }] }].
 */
export default function LandingFooter({ columns = [], blurb }) {
    return (
        <Box component="footer" sx={{ py: 6, bgcolor: '#111827', color: '#d1d5db' }}>
            <Container maxWidth="lg">
                <Box sx={{ mb: 4, display: 'grid', gap: 4, gridTemplateColumns: { xs: '1fr', md: 'repeat(4, 1fr)' } }}>
                    <Box>
                        <Box sx={{ mb: 2, color: 'common.white' }}>
                            <BrandLogo size={32} background="dark" />
                        </Box>
                        <Typography variant="body2">{blurb}</Typography>
                    </Box>
                    {columns.map((column) => (
                        <Box key={column.title}>
                            <Typography component="h4" sx={{ mb: 2, fontWeight: 600, color: 'common.white' }}>
                                {column.title}
                            </Typography>
                            <Box component="ul" sx={{ m: 0, p: 0, listStyle: 'none', display: 'grid', gap: 1 }}>
                                {column.links.map(({ label, href }) => (
                                    <li key={label}>
                                        <Link href={href} underline="none" variant="body2" sx={{ color: 'inherit', '&:hover': { color: 'common.white' } }}>
                                            {label}
                                        </Link>
                                    </li>
                                ))}
                            </Box>
                        </Box>
                    ))}
                </Box>
                <Divider sx={{ borderColor: '#1f2937' }} />
                <Typography variant="body2" align="center" sx={{ pt: 4 }}>
                    &copy; {new Date().getFullYear()} SAAT. All rights reserved.
                </Typography>
            </Container>
        </Box>
    );
}
