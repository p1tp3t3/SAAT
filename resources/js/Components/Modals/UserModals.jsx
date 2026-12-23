import { confirmCreate, confirmUpdate, useConfirm } from '@/Providers/ConfirmProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ResetPasswordButton from '@/Components/Buttons/ResetPasswordButton';
import UserFields, { editData, fullName, nameData, userRules } from '@/Components/Forms/UserFields';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { router, useForm } from '@inertiajs/react';
import Stack from '@mui/material/Stack';
import { useEffect, useState } from 'react';
import { checkForm } from '@/utils/validation';

/**
 * Create / edit user modal.
 * user: null to create; otherwise the user being edited.
 * showProgram: whether the Program select is visible (the details page hides it and keeps the current program).
 */
export function UserFormModal({ show, onClose, user = null, roles, programs = [], showProgram = true }) {
    const isEdit = !!user;
    const form = useForm({ id_number: '', ...nameData(null), email: '', role: '', program_id: '', program_ids: [], year_level: '', color: '' });

    // editing: Update is only possible once something that is sent was changed
    const [loaded, setLoaded] = useState(null);

    useEffect(() => {
        if (!show) {
            return;
        }

        form.clearErrors();
        const values = {
            id_number: user?.id_number ?? '',
            ...nameData(user),
            email: user?.email ?? '',
            role: user?.roles?.[0]?.name ?? '',
            program_id: user?.program_id ?? '',
            program_ids: user?.program_ids ?? [],
            year_level: user?.year_level ?? '',
            color: user?.color ?? '',
        };
        form.setData(values);
        setLoaded(values);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, user]);

    const changed = !isEdit || (loaded && JSON.stringify(editData(form.data)) !== JSON.stringify(editData(loaded)));

    const confirm = useConfirm();

    const submit = async (event) => {
        event.preventDefault();
        if (!checkForm(form, userRules(form.data, { isEdit, showProgram }))) {
            return;
        }
        const ok = await confirm(isEdit ? confirmUpdate('user', fullName(form.data) || user.name) : confirmCreate('user', fullName(form.data)));
        if (!ok) {
            return;
        }

        const options = { preserveScroll: true, onSuccess: onClose };

        if (isEdit) {
            form.transform(editData).put(route('admin.users.update', user.id), options);
        } else {
            form.transform((data) => data).post(route('admin.users.store'), options);
        }
    };

    return (
        <DialogShell show={show} onClose={form.processing ? undefined : onClose} maxWidth="sm" labelledBy="userModalTitle">
            <ModalHeader id="userModalTitle" title={isEdit ? 'Edit User' : 'Create User'} onClose={onClose} />

            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5} sx={{ pt: 1 }}>
                        <UserFields
                            form={form}
                            roles={roles}
                            programs={programs}
                            isEdit={isEdit}
                            showProgram={showProgram}
                            idNumber={user?.id_number}
                            passwordAction={isEdit && <ResetPasswordButton user={user} disabled={form.processing} />}
                        />
                    </Stack>
                </ModalBody>

                <ModalFooter>
                    <PrimaryButton
                        type="submit"
                        disabled={!changed}
                        title={changed ? undefined : 'Nothing was changed'}
                        loading={form.processing}
                        loadingText={isEdit ? 'Updating...' : 'Creating...'}
                    >
                        {isEdit ? 'Update User' : 'Create User'}
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}

export function DeleteUserModal({ user, onClose }) {
    const [busy, setBusy] = useState(false);

    const confirm = () =>
        router.delete(route('admin.users.destroy', user.id), {
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                onClose();
            },
        });

    return (
        <ConfirmDialog open={!!user} title="Delete user" confirmLabel="Delete User" onConfirm={confirm} onClose={onClose} busy={busy}>
            Are you sure you want to delete <strong>{user?.name ?? 'this user'}</strong>? This action cannot be undone.
        </ConfirmDialog>
    );
}
