import PageMeta from '@/Components/Others/PageMeta';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ProgramTable from '@/Components/Lists/ProgramTable';
import { DeleteProgramModal, ProgramFormModal } from '@/Components/Modals/ProgramModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import { router } from '@inertiajs/react';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import { useState } from 'react';

/** The programs: administrators manage them; activity organizers (canManage false) only view them. */
export default function Index({ programs, view = 'active', archivedCount = 0, canManage = false }) {
    // null = closed, { program: null } = add, { program } = edit
    const [formModal, setFormModal] = useState(null);
    const [deleting, setDeleting] = useState(null);

    return (
        <>
            <PageMeta title="Program Management" />
            <PageHeader
                title="Program Management"
                subtitle={canManage ? 'Manage academic programs used across users and activities.' : 'The academic programs used across users and activities.'}
                action={
                    canManage && (
                        <PrimaryButton size="large" startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={() => setFormModal({ program: null })}>
                            Add Program
                        </PrimaryButton>
                    )
                }
            />

            <FlashMessages />

            {/* the programs in use, or the archived ones (kept for the records that use them): administrators only */}
            {canManage && (
                <Tabs
                    value={view}
                    onChange={(event, value) => router.get(route('admin.programs.index'), value === 'archived' ? { view: 'archived' } : {}, { preserveScroll: true })}
                    aria-label="Programs"
                    sx={{ mb: 2, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
                >
                    <Tab value="active" label="Programs" />
                    <Tab value="archived" label={`Archived (${archivedCount})`} />
                </Tabs>
            )}

            <ProgramTable list={programs} archived={view === 'archived'} canManage={canManage} onEdit={(program) => setFormModal({ program })} onDelete={setDeleting} />

            {canManage && (
                <>
                    <ProgramFormModal show={!!formModal} program={formModal?.program ?? null} onClose={() => setFormModal(null)} />
                    <DeleteProgramModal program={deleting} onClose={() => setDeleting(null)} />
                </>
            )}
        </>
    );
}
