import Box from '@mui/material/Box';
import LinearProgress from '@mui/material/LinearProgress';
import Typography from '@mui/material/Typography';

/** A report being made in the queue (useReportExport): its progress bar from 0 to 100 % (the records, then the PDF page by page), and what it is doing. */
export default function ReportProgress({ report, error }) {
    const progress = report?.progress ?? 0;
    const text = error
        ? error
        : report?.status === 'done'
          ? 'The report is ready.'
          : report?.status === 'running'
            ? report.step || 'Gathering the records...'
            : 'Waiting for its turn in the queue...';

    return (
        <Box sx={{ width: '100%' }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', mb: 0.75 }}>
                <Typography variant="body2" sx={{ color: error ? 'error.main' : 'text.secondary' }}>
                    {text}
                </Typography>
                <Typography variant="body2" sx={{ fontWeight: 700 }}>
                    {progress}%
                </Typography>
            </Box>
            <LinearProgress
                variant="determinate"
                value={progress}
                color={error ? 'error' : report?.status === 'done' ? 'success' : 'primary'}
                sx={{ height: 8, borderRadius: 4 }}
            />
        </Box>
    );
}
