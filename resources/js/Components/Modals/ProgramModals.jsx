import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import ProgramFields from '@/Components/Forms/ProgramFields';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import { confirmCreate, confirmUpdate, useConfirm } from '@/Components/Modals/ConfirmProvider';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { programService } from '@/Services/Program/ProgramService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { router } from '@inertiajs/react';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';
import { checkForm, required } from '@/utils/validation';

/**
 * Add / edit program through ProgramService. program: null to add; otherwise the program being edited.
 * On success the dialog closes and the page reloads its data (the success message comes with it).
 */
export function ProgramFormModal({ show, program = null, onClose }) {
    const form = useServiceForm({ program_name: '', abbreviation: '' });
    const confirm = useConfirm();
    const notify = useNotice();

    useEffect(() => {
        if (show) {
            form.clearErrors();
            form.setData({ program_name: program?.program_name ?? '', abbreviation: program?.abbreviation ?? '' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, program]);

    const submit = async (event) => {
        event.preventDefault();
        if (!checkForm(form, { program_name: required('program name'), abbreviation: required('abbreviation') })) {
            return;
        }
        const name = form.data.abbreviation || form.data.program_name;
        if (!(await confirm(program ? confirmUpdate('program', name) : confirmCreate('program', name)))) {
            return;
        }

        await form.submit(() => (program ? programService.update(program.id, form.data) : programService.create(form.data)), {
            onSuccess: () => {
                onClose();
                router.reload({ preserveScroll: true });
            },
            // Field errors show under each field; this pop-up says something went wrong.
            onError: (fieldErrors, failure) => notify(submitErrorMessage(fieldErrors, failure), 'error'),
        });
    };

    return (
        <DialogShell show={show} onClose={form.processing ? undefined : onClose} maxWidth="sm" labelledBy="programFormModalTitle">
            <ModalHeader id="programFormModalTitle" title={program ? 'Edit Program' : 'Add Program'} onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <Stack spacing={2.5} sx={{ pt: 1 }}>
                        <ProgramFields form={form} />
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" loading={form.processing} loadingText="Saving...">
                        {program ? 'Save Changes' : 'Save Program'}
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}

/**
 * Delete a program through ProgramService. A program still in use is refused; the reason pops up.
 */
export function DeleteProgramModal({ program, onClose }) {
    const [busy, setBusy] = useState(false);
    const notify = useNotice();

    const archives = program ? !program.deletable : false;

    const remove = async () => {
        setBusy(true);
        try {
            const data = await programService.remove(program.id);
            onClose();
            notify(data.message);
            router.reload({ preserveScroll: true });
        } catch (error) {
            onClose();
            notify(error.message, 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <ConfirmDialog
            open={!!program}
            title={archives ? 'Archive Program' : 'Delete Program'}
            confirmLabel={archives ? 'Archive Program' : 'Delete Program'}
            tone={archives ? 'primary' : 'danger'}
            onConfirm={remove}
            onClose={onClose}
            busy={busy}
        >
            {archives ? (
                <>
                    <strong>{program?.program_name}</strong> ({program?.abbreviation}) is used by users, enrollments or activities, so it will be <strong>archived</strong> instead
                    of deleted: those records keep it, but it is no longer offered for new accounts or activities. You can restore it from the Archived tab.
                </>
            ) : (
                <>
                    Are you sure you want to delete <strong>{program?.program_name}</strong> ({program?.abbreviation})?
                    <Typography variant="caption" component="p" sx={{ mt: 1 }}>
                        Nothing uses this program. This action cannot be undone.
                    </Typography>
                </>
            )}
        </ConfirmDialog>
    );
}
