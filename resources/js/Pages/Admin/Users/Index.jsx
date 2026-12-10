import PageMeta from '@/Components/Others/PageMeta';
import ActionButton from '@/Components/Buttons/ActionButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ImportResultsCard from '@/Components/Cards/ImportResultsCard';
import UserTable from '@/Components/Lists/UserTable';
import BulkUpdateStudentsModal from '@/Components/Modals/BulkUpdateStudentsModal';
import ImportUsersModal from '@/Components/Modals/ImportUsersModal';
import { DeleteUserModal, UserFormModal } from '@/Components/Modals/UserModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import { pickFilter, TermPicker } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import { Link, usePage } from '@inertiajs/react';
import Button from '@mui/material/Button';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import { useState } from 'react';

const buttonSx = { px: 2.5, py: 1, fontSize: '0.875rem' };

export default function Index({ users, roles, programs, filters = {}, schoolYears, selectedSchoolYear, selectedSemester }) {
    const { flash, errors, auth } = usePage().props;
    // null = closed, { user: null } = create, { user } = edit
    const [userModal, setUserModal] = useState(null);
    const [deleting, setDeleting] = useState(null);
    // Keep the import dialog open when the upload was rejected.
    const [importOpen, setImportOpen] = useState(() => Boolean(errors.import_file || errors.program_id));
    // the bulk update of students' program and year level (kept open when the upload was rejected)
    const [bulkOpen, setBulkOpen] = useState(() => Boolean(errors.bulk_file || errors.guidelines_accepted));

    const errorList = Object.values(errors);

    return (
        <>
            <PageMeta title="User Management" />
            <PageHeader
                title="User Management"
                subtitle="Manage system users and roles"
                action={
                    <>
                        {/* the main action solid, the others tinted (as on the other pages' headers) */}
                        <ActionButton
                            color="secondary"
                            icon={<Icon name="refresh" className="h-4 w-4" />}
                            onClick={() => setBulkOpen(true)}
                            title="Change students' program and year level from a file (e.g. for a new semester)"
                            sx={buttonSx}
                        >
                            Update Year Levels
                        </ActionButton>
                        <ActionButton color="success" icon={<Icon name="upload" className="h-4 w-4" />} onClick={() => setImportOpen(true)} sx={buttonSx}>
                            Import Users
                        </ActionButton>
                        <PrimaryButton startIcon={<Icon name="userAdd" className="h-5 w-5" />} onClick={() => setUserModal({ user: null })}>
                            Add User
                        </PrimaryButton>
                    </>
                }
            />

            {!userModal && !importOpen && !bulkOpen && errorList.length > 0 && (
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

            {filters.status && (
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

            {selectedSchoolYear && (
                <Alert severity="info" sx={{ mb: 2 }}>
                    Showing the students enrolled in the school year or semester picked (staff accounts are not in a school year).
                </Alert>
            )}

            <UserTable
                list={users}
                currentUserId={auth.user.id}
                onEdit={(user) => setUserModal({ user })}
                onDelete={setDeleting}
                filter={
                    <>
                        <TextField
                            select
                            size="small"
                            value={filters.role ?? ''}
                            onChange={(event) => pickFilter('role', event.target.value)}
                            sx={{ minWidth: 160 }}
                            slotProps={{ select: { displayEmpty: true, inputProps: { 'aria-label': 'Role' } } }}
                        >
                            <MenuItem value="">All roles</MenuItem>
                            {roles.map((role) => (
                                <MenuItem key={role.id} value={role.name}>
                                    {role.display_name || role.name}
                                </MenuItem>
                            ))}
                        </TextField>
                        <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />
                    </>
                }
            />

            <UserFormModal show={!!userModal} onClose={() => setUserModal(null)} user={userModal?.user ?? null} roles={roles} programs={programs} />
            <DeleteUserModal user={deleting} onClose={() => setDeleting(null)} />
            <ImportUsersModal show={importOpen} onClose={() => setImportOpen(false)} programs={programs} />
            <BulkUpdateStudentsModal show={bulkOpen} onClose={() => setBulkOpen(false)} />
        </>
    );
}
