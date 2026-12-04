import PageMeta from '@/Components/Others/PageMeta';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ImportResultsCard from '@/Components/Cards/ImportResultsCard';
import UserTable from '@/Components/Lists/UserTable';
import ImportUsersModal from '@/Components/Modals/ImportUsersModal';
import { DeleteUserModal, UserFormModal } from '@/Components/Modals/UserModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import { Link, usePage } from '@inertiajs/react';
import Button from '@mui/material/Button';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import { useState } from 'react';

export default function Index({ users, roles, programs, filters = {} }) {
    const { flash, errors, auth } = usePage().props;
    // null = closed, { user: null } = create, { user } = edit
    const [userModal, setUserModal] = useState(null);
    const [deleting, setDeleting] = useState(null);
    // Keep the import dialog open when the upload was rejected.
    const [importOpen, setImportOpen] = useState(() => Boolean(errors.import_file || errors.program_id));

    const errorList = Object.values(errors);

    return (
        <>
            <PageMeta title="User Management" />
            <PageHeader
                title="User Management"
                subtitle="Manage system users and roles"
                action={
                    <>
                        <PrimaryButton size="large" color="success" startIcon={<Icon name="upload" className="h-5 w-5" />} onClick={() => setImportOpen(true)}>
                            Import Users
                        </PrimaryButton>
                        <PrimaryButton size="large" startIcon={<Icon name="userAdd" className="h-5 w-5" />} onClick={() => setUserModal({ user: null })}>
                            Add User
                        </PrimaryButton>
                    </>
                }
            />

            {!userModal && !importOpen && errorList.length > 0 && (
                <Alert severity="error" sx={{ mb: 3 }} role="alert">
                    <strong>Please correct the following:</strong>
                    <Box component="ul" sx={{ m: 0, mt: 1, pl: 2.5 }}>
                        {errorList.map((error) => (
                            <li key={error}>{error}</li>
                        ))}
                    </Box>
                </Alert>
            )}

            <FlashMessages />

            {(filters.status || filters.role) && (
                <Alert
                    severity="info"
                    sx={{ mb: 2 }}
                    action={
                        <Button color="inherit" size="small" component={Link} href={route('admin.users.index')}>
                            Show all
                        </Button>
                    }
                >
                    Showing {filters.status === 'active' ? 'active' : filters.status === 'inactive' ? 'deactivated' : ''} {filters.role ? `${filters.role} ` : ''}accounts only.
                </Alert>
            )}

            <ImportResultsCard flash={flash} />

            <UserTable list={users} currentUserId={auth.user.id} onEdit={(user) => setUserModal({ user })} onDelete={setDeleting} />

            <UserFormModal show={!!userModal} onClose={() => setUserModal(null)} user={userModal?.user ?? null} roles={roles} programs={programs} />
            <DeleteUserModal user={deleting} onClose={() => setDeleting(null)} />
            <ImportUsersModal show={importOpen} onClose={() => setImportOpen(false)} programs={programs} />
        </>
    );
}
