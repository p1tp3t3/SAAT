import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { securityService } from '@/Services/Security/SecurityService';
import Alert from '@mui/material/Alert';
import MenuItem from '@mui/material/MenuItem';
import Stack from '@mui/material/Stack';
import TextField from '@mui/material/TextField';
import { useEffect, useState } from 'react';

/**
 * Blocks an IP address (Security Monitor, dashboard): the address (fixed: the row's) and how long. onBlocked: after
 * it is blocked (e.g. reload the page's data).
 */
export default function BlockIpDialog({ show, initialIp, durations, onClose, onBlocked }) {
    const notify = useNotice();
    const [data, setData] = useState({ ip: '', duration: '1440' });
    const [errors, setErrors] = useState({});
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (show) {
            setData({ ip: initialIp ?? '', duration: '1440' });
            setErrors({});
        }
    }, [show, initialIp]);

    const set = (key) => (event) => {
        setData((current) => ({ ...current, [key]: event.target.value }));
        setErrors((current) => ({ ...current, [key]: undefined }));
    };

    const submit = async (event) => {
        event.preventDefault();
        setProcessing(true);
        try {
            notify((await securityService.block(data)).message, 'success');
            onClose();
            onBlocked?.();
        } catch (error) {
            setErrors(Object.fromEntries(Object.entries(error.errors ?? {}).map(([field, messages]) => [field, Array.isArray(messages) ? messages[0] : messages])));
            notify(error.message || 'The IP address could not be blocked.', 'error');
        } finally {
            setProcessing(false);
        }
    };

    return (
        <DialogShell show={show} onClose={processing ? undefined : onClose} maxWidth="sm" labelledBy="blockIpTitle">
            <ModalHeader id="blockIpTitle" title="Block IP Address" onClose={processing ? undefined : onClose} />
            <ModalForm onSubmit={submit}>
                <ModalBody>
                    <Stack spacing={2.5} sx={{ pt: 1 }}>
                        <TextField
                            label="IP address"
                            value={data.ip}
                            error={Boolean(errors.ip)}
                            helperText={errors.ip}
                            slotProps={{ htmlInput: { readOnly: true, style: { fontFamily: 'monospace' } } }}
                        />
                        <TextField select label="Block for" value={data.duration} onChange={set('duration')} error={Boolean(errors.duration)} helperText={errors.duration}>
                            {durations.map((option) => (
                                <MenuItem key={option.value} value={option.value}>
                                    {option.label}
                                </MenuItem>
                            ))}
                        </TextField>
                        <Alert severity="warning">Every request from this address is refused at once: anyone using it cannot open any page of the system, signed in or not.</Alert>
                    </Stack>
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" color="error" loading={processing} loadingText="Blocking..." startIcon={<Icon name="ban" className="h-4 w-4" />}>
                        Block IP Address
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}
