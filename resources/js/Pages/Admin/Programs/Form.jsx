import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import { confirmCreate, confirmUpdate, useConfirm } from '@/Providers/ConfirmProvider';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import ProgramFields from '@/Components/Forms/ProgramFields';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import { programService } from '@/Services/Program/ProgramService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { useNotice } from '@/Providers/NoticeProvider';
import { router } from '@inertiajs/react';
import Stack from '@mui/material/Stack';
import { checkForm, required } from '@/utils/validation';

/**
 * Standalone create / edit program page (the index page also offers a modal).
 */
export default function Form({ program }) {
    const isEdit = !!program;
    const form = useServiceForm({
        program_name: program?.program_name ?? '',
        abbreviation: program?.abbreviation ?? '',
    });

    const confirm = useConfirm();
    const notify = useNotice();

    const submit = async (event) => {
        event.preventDefault();
        if (!checkForm(form, { program_name: required('program name'), abbreviation: required('abbreviation') })) {
            return;
        }
        const name = form.data.abbreviation || form.data.program_name;
        if (!(await confirm(isEdit ? confirmUpdate('program', name) : confirmCreate('program', name)))) {
            return;
        }
        await form.submit(() => (isEdit ? programService.update(program.id, form.data) : programService.create(form.data)), {
            onSuccess: () => router.visit(route('admin.programs.index')),
            // Field errors show under each field; this pop-up says something went wrong.
            onError: (fieldErrors, failure) => notify(submitErrorMessage(fieldErrors, failure), 'error'),
        });
    };

    const heading = isEdit ? `${program.abbreviation} - Edit` : 'Create Program';

    return (
        <>
            <PageMeta title={heading} />
            <PageHeader title={heading} subtitle={isEdit ? "Change this program's details" : 'Add a new program'} action={<BackButton href={route('admin.programs.index')} />} />
            <ContentCard maxWidth={672} component="form" onSubmit={submit} noValidate busy={form.processing}>
                <Stack spacing={3}>
                    <ProgramFields form={form} />
                    <Stack direction="row" spacing={2}>
                        <PrimaryButton type="submit" size="large" loading={form.processing} loadingText="Saving...">
                            {isEdit ? 'Update Program' : 'Save Program'}
                        </PrimaryButton>
                        <SecondaryButton size="large" href={route('admin.programs.index')} disabled={form.processing}>
                            Cancel
                        </SecondaryButton>
                    </Stack>
                </Stack>
            </ContentCard>
        </>
    );
}
