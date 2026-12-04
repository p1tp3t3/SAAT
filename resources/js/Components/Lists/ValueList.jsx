import Divider from '@mui/material/Divider';
import List from '@mui/material/List';
import { Link } from '@inertiajs/react';
import ListItem from '@mui/material/ListItem';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { Fragment } from 'react';

/**
 * Titled card listing label / value pairs (e.g. attendance per day, programs below target).
 * items: [{ key, label, value, valueColor?, href? }]; a row with href opens that page (hover tint, ripple on click).
 */
export default function ValueList({ title, list, empty = 'No data available.', sx }) {
    return (
        <Paper sx={[{ overflow: 'hidden', boxShadow: 2, height: '100%' }, ...(Array.isArray(sx) ? sx : [sx])]}>
            <Typography variant="h6" sx={{ fontWeight: 600, fontSize: '1rem', px: 3, py: 2, borderBottom: 1, borderColor: 'divider' }}>
                {title}
            </Typography>
            {list.length === 0 ? (
                <Typography variant="body2" sx={{ color: 'text.secondary', px: 3, py: 3 }}>
                    {empty}
                </Typography>
            ) : (
                <List dense disablePadding>
                    {list.map((item, index) => (
                        <Fragment key={item.key ?? item.label}>
                            {index > 0 && <Divider component="li" />}
                            {item.href ? (
                                <li>
                                    <ListItemButton component={Link} href={item.href} sx={{ px: 3, py: 1.25, gap: 2 }}>
                                        <ListItemText primary={item.label} slotProps={{ primary: { sx: { fontSize: '0.875rem' } } }} />
                                        <Typography sx={{ fontWeight: 600, color: item.valueColor ?? 'text.primary' }}>{item.value}</Typography>
                                    </ListItemButton>
                                </li>
                            ) : (
                                <ListItem
                                    sx={{ px: 3, py: 1.25 }}
                                    secondaryAction={<Typography sx={{ fontWeight: 600, color: item.valueColor ?? 'text.primary' }}>{item.value}</Typography>}
                                >
                                    <ListItemText primary={item.label} slotProps={{ primary: { sx: { fontSize: '0.875rem' } } }} />
                                </ListItem>
                            )}
                        </Fragment>
                    ))}
                </List>
            )}
        </Paper>
    );
}
