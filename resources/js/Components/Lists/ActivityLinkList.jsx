import { Link } from '@inertiajs/react';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Typography from '@mui/material/Typography';

/**
 * Activities as links to their details page, each with a detail line under the title.
 * detail(activity) returns that line; hrefFor(activity) the link (admin details page by default).
 */
export default function ActivityLinkList({ list, detail, empty = 'No activities yet', hrefFor = (activity) => route('admin.activities.show', activity.id) }) {
    if (!list.length) {
        return <Typography sx={{ color: 'text.secondary' }}>{empty}</Typography>;
    }

    return (
        <List disablePadding sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
            {list.map((activity) => (
                <ListItemButton key={activity.id} component={Link} href={hrefFor(activity)} sx={{ border: 1, borderColor: 'divider', borderRadius: '5px' }}>
                    <ListItemText
                        primary={activity.title}
                        secondary={detail(activity)}
                        slotProps={{ primary: { color: 'primary', sx: { fontWeight: 600, fontSize: '0.875rem' } }, secondary: { sx: { fontSize: '0.75rem' } } }}
                    />
                </ListItemButton>
            ))}
        </List>
    );
}
