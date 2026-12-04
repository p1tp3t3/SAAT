import PageMeta from '@/Components/Others/PageMeta';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ActivityTable from '@/Components/Lists/ActivityTable';
import { ActivityListModal, DeleteActivityModal } from '@/Components/Modals/ActivityModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import { router, usePage } from '@inertiajs/react';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import { useState } from 'react';

export default function Index({ activities, scheduleActivities, programs, view = 'active', archivedCount = 0 }) {
    const { errors } = usePage().props;
    // Reopen the create modal when the server rejected a submission.
    const [modal, setModal] = useState(() => (Object.keys(errors).length ? { activity: null } : null));
    const [deleting, setDeleting] = useState(null);

    return (
        <>
            <PageMeta title="Activity Management" />
            <PageHeader
                title="Activity Management"
                subtitle="Manage all school activities and events"
                action={
                    <PrimaryButton size="large" startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={() => setModal({ activity: null })}>
                        Create Activity
                    </PrimaryButton>
                }
            />

            <FlashMessages keys={['success']} />

            {/* the activities in use, or the archived ones (kept for their attendance records) */}
            <Tabs
                value={view}
                onChange={(event, value) => router.get(route('admin.activities.index'), value === 'archived' ? { view: 'archived' } : {}, { preserveScroll: true })}
                aria-label="Activities"
                sx={{ mb: 2, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
            >
                <Tab value="active" label="Activities" />
                <Tab value="archived" label={`Archived (${archivedCount})`} />
            </Tabs>

            <ActivityTable list={activities} archived={view === 'archived'} onEdit={(activity) => setModal({ activity })} onDelete={setDeleting} />

            <ActivityListModal show={!!modal} onClose={() => setModal(null)} activity={modal?.activity ?? null} programs={programs} scheduleActivities={scheduleActivities} />
            <DeleteActivityModal activity={deleting} onClose={() => setDeleting(null)} />
        </>
    );
}
