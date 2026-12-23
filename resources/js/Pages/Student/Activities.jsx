import StudentActivityTable from '@/Components/Lists/StudentActivityTable';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import { Link } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';

/**
 * Every activity the student can join, with its status and whether they attended it.
 * missedOnly (?show=missed, from the dashboard's Missed card): the server sends only the completed ones they missed.
 */
export default function Activities({ activities, missedOnly = false }) {
    return (
        <>
            <PageMeta
                title={missedOnly ? 'Missed Activities' : 'Activities'}
                heading={missedOnly ? 'Missed Activities' : 'Activities'}
                subtitle={missedOnly ? 'Completed activities you did not attend' : 'Activities you can attend'}
            />
            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                {missedOnly && (
                    <Alert
                        severity="info"
                        sx={{ mb: 2, alignItems: 'center' }}
                        action={
                            <Button component={Link} href={route('student.activities.index')} size="small" color="inherit">
                                Show all
                            </Button>
                        }
                    >
                        Showing only the activities you missed.
                    </Alert>
                )}
                <StudentActivityTable list={activities} />
            </Box>
            <BottomNav hideFrom="lg" />
        </>
    );
}
