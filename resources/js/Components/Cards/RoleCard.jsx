import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import List from '@mui/material/List';
import ListItem from '@mui/material/ListItem';
import ListItemIcon from '@mui/material/ListItemIcon';
import ListItemText from '@mui/material/ListItemText';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';

/** Landing-page role card: blue top edge, title, subtitle and a checklist. featured: slightly raised. */
export default function RoleCard({ title, subtitle, items = [], featured = false }) {
    return (
        <Paper
            sx={{
                height: '100%',
                overflow: 'hidden',
                borderTop: 6,
                borderColor: 'primary.main',
                boxShadow: featured ? 10 : 4,
                transform: { md: featured ? 'scale(1.05)' : 'none' },
                transition: 'box-shadow .2s',
                '&:hover': { boxShadow: 12 },
            }}
        >
            <Box sx={{ p: 4 }}>
                <Typography component="h3" sx={{ mb: 1.5, fontWeight: 700, fontSize: '1.2rem' }}>
                    {title}
                </Typography>
                <Typography sx={{ mb: 3, color: 'text.secondary' }}>{subtitle}</Typography>
                <List dense disablePadding>
                    {items.map((item) => (
                        <ListItem key={item} disableGutters sx={{ py: 0.25 }}>
                            <ListItemIcon sx={{ minWidth: 28, color: 'primary.main' }}>
                                <Icon name="check" className="h-4 w-4" />
                            </ListItemIcon>
                            <ListItemText primary={item} slotProps={{ primary: { sx: { color: 'text.secondary', fontSize: '0.875rem' } } }} />
                        </ListItem>
                    ))}
                </List>
            </Box>
        </Paper>
    );
}
