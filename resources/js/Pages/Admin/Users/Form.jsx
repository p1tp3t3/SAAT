import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import { confirmCreate, confirmUpdate, useConfirm } from '@/Providers/ConfirmProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import UserFields, { editData, fullName, nameData, userRules } from '@/Components/Forms/UserFields';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import ResetPasswordButton from '@/Components/Buttons/ResetPasswordButton';
import { useForm } from '@inertiajs/react';
import Stack from '@mui/material/Stack';
import { checkForm } from '@/utils/validation';

/**
 * Standalone create / edit user page (the users index also offers a modal).
 */
export default function Form({ user, roles, programs }) {
    const isEdit = !!user;
    // back to the user's page: a student's profile, a program head's details, else the list
    const backHref = !isEdit
        ? route('admin.users.index')
        : user.roles?.some((role) => role.name === 'Student')
          ? route('students.profile', user.id)
          : user.has_page !== false
            ? route('admin.users.show', user.id)
            : route('admin.users.index');
    const form = useForm({
        id_number: user?.id_number ?? '',
        ...nameData(user),
        email: user?.email ?? '',
        role: user?.roles?.[0]?.name ?? '',
        program_id: user?.program_id ?? '',
        program_ids: user?.program_ids ?? [],
        year_level: user?.year_level ?? '',
        section_id: user?.section_id ?? '',
        color: user?.color ?? '',
    });

    // a student already: their program, year level and section are changed on the Enrollment tab (Add Enrollment),
    // not here (made a student here: they are chosen, as their first enrollment)
    const enrolled = isEdit && user.roles?.some((role) => role.name === 'Student');
    const showProgram = !(enrolled && form.data.role === 'Student');

    const confirm = useConfirm();

    const submit = async (event) => {
        event.preventDefault();
        if (!checkForm(form, userRules(form.data, { isEdit, showProgram }))) {
            return;
        }
        if (!(await confirm(isEdit ? confirmUpdate('user', fullName(form.data)) : confirmCreate('user', fullName(form.data))))) {
            return;
        }
        // editing: only what can be changed is sent
        isEdit ? form.transform(editData).put(route('admin.users.update', user.id)) : form.post(route('admin.users.store'));
    };

    return (
        <>
            <PageMeta title={isEdit ? `${user.name} - Edit` : 'Create User'} />
            <PageHeader
                title={isEdit ? `${user.name} - Edit` : 'Create New User'}
                subtitle={isEdit ? user.email : 'Add a new user to the system'}
                action={<BackButton href={backHref} />}
            />

            <ContentCard maxWidth={672} component="form" onSubmit={submit} noValidate busy={form.processing}>
                <Stack spacing={3}>
                    <UserFields
                        form={form}
                        roles={roles}
                        programs={programs}
                        isEdit={isEdit}
                        showProgram={showProgram}
                        idNumber={user?.id_number}
                        passwordAction={isEdit && <ResetPasswordButton user={user} disabled={form.processing} />}
                    />
                    <Stack direction="row" spacing={2}>
                        <PrimaryButton
                            type="submit"
                            size="large"
                            disabled={isEdit && !form.isDirty}
                            title={isEdit && !form.isDirty ? 'Nothing was changed' : undefined}
                            loading={form.processing}
                            loadingText={isEdit ? 'Updating...' : 'Creating...'}
                        >
                            {isEdit ? 'Update User' : 'Create User'}
                        </PrimaryButton>
                        <SecondaryButton size="large" href={backHref} disabled={form.processing}>
                            Cancel
                        </SecondaryButton>
                    </Stack>
                </Stack>
            </ContentCard>
        </>
    );
}
