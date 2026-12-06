import Icon from '@/Components/Others/Icon';
import Button from '@mui/material/Button';

/** "Generate Report": the record's PDF report, opened in a new tab (where it can be printed or downloaded). */
export default function GenerateReportButton({ href, label = 'Generate Report', sx }) {
    return (
        <Button
            variant="contained"
            size="small"
            component="a"
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            startIcon={<Icon name="document" className="h-4 w-4" />}
            sx={sx}
        >
            {label}
        </Button>
    );
}
