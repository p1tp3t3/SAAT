import BatchProgressCard from '@/Components/Cards/BatchProgressCard';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * A students' bulk update running on the queue: one UpdateStudentEnrollmentJob per student in a job batch. Shows the
 * batch's 0-100 % and opens the summary on the users page as soon as every job has run.
 */
export default function BulkUpdateProgress({ batch }) {
    return (
        <>
            <PageMeta title="Updating Students" heading="Updating Students" subtitle="Each student's program and year level is updated by its own job in the queue" />
            <Box sx={{ maxWidth: 720, mx: 'auto' }}>
                <BatchProgressCard
                    batch={batch}
                    title="Student Enrollment Update"
                    unit={['student', 'students']}
                    done={{ label: 'Updated', value: batch.updated }}
                    status={{
                        working: 'Updating students...',
                        stopping: 'Stopping: the remaining students will be left as they are...',
                        done: 'All students processed. Opening the results...',
                        stopped: 'Update stopped. Opening the results...',
                    }}
                    stopUrl={route('admin.users.bulk-update.stop', batch.id)}
                    stopLabel="Stop update"
                    finishUrl={route('admin.users.bulk-update.finish', batch.id)}
                    ariaLabel="Year level update progress"
                />
            </Box>
        </>
    );
}
