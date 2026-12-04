import SectionCard from '@/Components/Cards/SectionCard';
import Icon from '@/Components/Others/Icon';
import PageMeta from '@/Components/Others/PageMeta';
import { router } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import LinearProgress from '@mui/material/LinearProgress';
import Typography from '@mui/material/Typography';
import { useEffect, useRef, useState } from 'react';

/** Seconds without any progress before the page says the queue worker may not be running. */
const WORKER_HINT_AFTER = 6;

function Count({ label, value, color }) {
    return (
        <Box sx={{ textAlign: 'center' }}>
            <Typography sx={{ fontWeight: 700, fontSize: '1.125rem', color }}>{value}</Typography>
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
        </Box>
    );
}

/**
 * A user import running on the queue: one job per account in a job batch. Shows the batch's 0-100 % and opens the
 * import summary on the users page as soon as every job has run.
 */
export default function ImportProgress({ batch }) {
    const [stopping, setStopping] = useState(false);
    const [waited, setWaited] = useState(0);
    const lastProcessed = useRef(batch.processed);

    const done = batch.finished;

    // Reload only the batch every second until it is done, then show the summary.
    useEffect(() => {
        if (done) {
            const timer = setTimeout(() => router.visit(route('admin.users.import.finish', batch.id)), 800);
            return () => clearTimeout(timer);
        }
        const timer = setInterval(() => router.reload({ only: ['batch'] }), 1000);
        return () => clearInterval(timer);
    }, [done, batch.id]);

    // Seconds since the last job finished (for the "is the worker running?" hint).
    useEffect(() => {
        if (batch.processed !== lastProcessed.current) {
            lastProcessed.current = batch.processed;
            setWaited(0);
            return undefined;
        }
        const timer = setTimeout(() => setWaited((seconds) => seconds + 1), 1000);
        return () => clearTimeout(timer);
    }, [batch.processed, waited]);

    const stop = () => {
        setStopping(true);
        router.delete(route('admin.users.import.batch.cancel', batch.id), { preserveScroll: true, onFinish: () => setStopping(false) });
    };

    const status = done
        ? batch.cancelled
            ? 'Import stopped. Opening the results...'
            : 'All accounts processed. Opening the results...'
        : batch.cancelled
          ? 'Stopping: the remaining accounts will not be created...'
          : 'Creating accounts...';

    return (
        <>
            <PageMeta title="Importing Users" heading="Importing Users" subtitle="Each account is created by its own job in the queue" />
            <Box sx={{ maxWidth: 720, mx: 'auto' }}>
                <SectionCard title="Account Generation" subtitle={`${batch.total} ${batch.total === 1 ? 'account' : 'accounts'} in this batch`}>
                    <Box sx={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', mb: 1 }}>
                        <Typography sx={{ fontWeight: 600 }}>{status}</Typography>
                        <Typography sx={{ fontWeight: 700, fontSize: '1.375rem', color: 'primary.main' }} aria-live="polite">
                            {batch.progress}%
                        </Typography>
                    </Box>
                    <LinearProgress
                        variant="determinate"
                        value={batch.progress}
                        color={batch.cancelled ? 'warning' : 'primary'}
                        aria-label="Import progress"
                        sx={{ height: 12, borderRadius: 6 }}
                    />
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 1 }}>
                        {batch.processed} of {batch.total} jobs processed
                    </Typography>

                    <Box sx={{ mt: 3, display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 2, py: 2, borderTop: 1, borderBottom: 1, borderColor: 'divider' }}>
                        <Count label="Created" value={batch.created} color="success.main" />
                        <Count label="Failed" value={batch.failed} color={batch.failed ? 'error.main' : 'text.primary'} />
                        <Count label="Remaining" value={Math.max(0, batch.total - batch.processed)} />
                    </Box>

                    {!done && batch.processed === 0 && waited >= WORKER_HINT_AFTER && (
                        <Alert severity="info" sx={{ mt: 2 }}>
                            Waiting for the queue worker. Make sure it is running: <code>php artisan queue:work</code>
                        </Alert>
                    )}

                    <Box sx={{ mt: 3, display: 'flex', justifyContent: 'flex-end', gap: 1.5 }}>
                        {!done && !batch.cancelled && (
                            <Button color="error" variant="outlined" onClick={stop} disabled={stopping} startIcon={<Icon name="stop" className="h-4 w-4" />}>
                                Stop import
                            </Button>
                        )}
                        {batch.cancelled && !done && (
                            <Button variant="contained" onClick={() => router.visit(route('admin.users.import.finish', batch.id))}>
                                View results
                            </Button>
                        )}
                    </Box>
                </SectionCard>
            </Box>
        </>
    );
}
