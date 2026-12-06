import BatchProgressCard from '@/Components/Cards/BatchProgressCard';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * A user import running on the queue: one job per account in a job batch. Shows the batch's 0-100 % and opens the
 * import summary on the users page as soon as every job has run.
 */
export default function ImportProgress({ batch }) {
    return (
        <>
            <PageMeta title="Importing Users" heading="Importing Users" subtitle="Each account is created by its own job in the queue" />
            <Box sx={{ maxWidth: 720, mx: 'auto' }}>
                <BatchProgressCard
                    batch={batch}
                    title="Account Generation"
                    unit={['account', 'accounts']}
                    done={{ label: 'Created', value: batch.created }}
                    status={{
                        working: 'Creating accounts...',
                        stopping: 'Stopping: the remaining accounts will not be created...',
                        done: 'All accounts processed. Opening the results...',
                        stopped: 'Import stopped. Opening the results...',
                    }}
                    stopUrl={route('admin.users.import.batch.cancel', batch.id)}
                    stopLabel="Stop import"
                    finishUrl={route('admin.users.import.finish', batch.id)}
                    ariaLabel="Import progress"
                />
            </Box>
        </>
    );
}
