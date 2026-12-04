import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Button from '@mui/material/Button';

/**
 * "Back" to the page a detail page was opened from (e.g. Activities → an activity → its analytics), for the
 * title bar: <PageHeader action={<BackButton href={...} />} />.
 */
export default function BackButton({ href, label = 'Back' }) {
    return (
        <Button component={Link} href={href} size="small" startIcon={<Icon name="arrowLeft" className="h-4 w-4" />} sx={{ whiteSpace: 'nowrap' }}>
            {label}
        </Button>
    );
}
