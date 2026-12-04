import ParticipantActivityTable from '@/Components/Lists/ParticipantActivityTable';
import BottomNav from '@/Components/Others/BottomNav';
import PageMeta from '@/Components/Others/PageMeta';
import Box from '@mui/material/Box';

/**
 * Every activity the participant can join, with its status and whether they attended it.
 */
export default function Activities({ activities }) {
    return (
        <>
            <PageMeta title="Activities" heading="Activities" subtitle="Activities you can attend" />
            <Box sx={{ pb: { xs: 12, lg: 0 } }}>
                <ParticipantActivityTable list={activities} />
            </Box>
            <BottomNav hideFrom="lg" />
        </>
    );
}
