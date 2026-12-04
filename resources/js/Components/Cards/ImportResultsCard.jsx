import ImportErrorTable from '@/Components/Lists/ImportErrorTable';
import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/**
 * Result of a committed user import (from the session flash).
 */
export default function ImportResultsCard({ flash }) {
    const summary = flash.import_summary;

    if (!summary) {
        return null;
    }

    const figures = [
        ['Data rows', summary.processed, 'text.primary'],
        ['Imported', summary.imported, 'success.main'],
        ['Failed', summary.failed, 'error.main'],
        ['Duplicates', summary.duplicates, 'warning.main'],
    ];

    return (
        <Paper
            component="section"
            aria-live="polite"
            sx={(theme) => ({ mb: 3, p: 2.5, border: 1, borderColor: alpha(theme.palette.primary.main, 0.3), bgcolor: alpha(theme.palette.primary.main, 0.06), boxShadow: 0 })}
        >
            <Box sx={{ display: 'flex', flexWrap: 'wrap', alignItems: 'flex-start', justifyContent: 'space-between', gap: 2 }}>
                <Box>
                    <Typography sx={{ fontWeight: 700, fontSize: '1rem' }} variant="h6">
                        Import results
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                        {flash.import_message}
                    </Typography>
                </Box>
                {flash.import_error_report_url && (
                    <Button size="small" href={flash.import_error_report_url} startIcon={<Icon name="download" className="h-4 w-4" />}>
                        Download error report
                    </Button>
                )}
            </Box>
            <Box sx={{ mt: 2, display: 'grid', gridTemplateColumns: { xs: 'repeat(2, 1fr)', sm: 'repeat(4, 1fr)' }, gap: 1.5 }}>
                {figures.map(([label, value, color]) => (
                    <Box key={label}>
                        <Typography sx={{ color: 'text.secondary' }} variant="caption">
                            {label}
                        </Typography>
                        <Typography sx={{ fontWeight: 700, color: color }}>{value}</Typography>
                    </Box>
                ))}
            </Box>
            {flash.import_errors?.length > 0 && <ImportErrorTable list={flash.import_errors} />}
        </Paper>
    );
}
