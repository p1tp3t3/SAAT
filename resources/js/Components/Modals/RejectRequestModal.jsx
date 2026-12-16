import DangerButton from '@/Components/Buttons/DangerButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import TextInput from '@/Components/Inputs/TextInput';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { useConfirm } from '@/Providers/ConfirmProvider';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

/** Rejecting an attendance request: the reason (required), then a confirmation. onReject(reason) returns a promise; its error is shown under the field. */
export default function RejectRequestModal({ request, onReject, onClose }) {
    const confirm = useConfirm();
    const [reason, setReason] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        setReason('');
        setError('');
    }, [request]);

    const submit = async (event) => {
        event.preventDefault();
        const message = (
            <>
                The {request.mode} of <strong>{request.name}</strong> will not be recorded, with the reason “{reason.trim()}”. This cannot be undone.
            </>
        );
        if (!(await confirm({ title: 'Reject request?', message, confirmLabel: 'Reject', tone: 'danger' }))) {
            return;
        }
        setBusy(true);
        try {
            await onReject(reason.trim());
        } catch (failure) {
            setError(failure.message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <DialogShell show={Boolean(request)} onClose={busy ? undefined : onClose} maxWidth="xs" labelledBy="rejectRequestTitle">
            <ModalHeader id="rejectRequestTitle" title="Reject Request" onClose={busy ? undefined : onClose} />
            <ModalForm onSubmit={submit} busy={busy}>
                <ModalBody>
                    <Typography variant="body2" sx={{ mb: 2 }}>
                        {request?.mode} of <strong>{request?.name}</strong> for <strong>{request?.activity}</strong> ({request?.submitted_at})
                    </Typography>
                    <TextInput
                        label="Reason"
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        error={error}
                        multiline
                        minRows={3}
                        isFocused
                        slotProps={{ htmlInput: { maxLength: 500 } }}
                    />
                </ModalBody>
                <ModalFooter>
                    <SecondaryButton onClick={onClose} disabled={busy}>
                        Cancel
                    </SecondaryButton>
                    <DangerButton type="submit" loading={busy} disabled={!reason.trim()}>
                        Reject
                    </DangerButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}
