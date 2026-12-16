import ActionButton from '@/Components/Buttons/ActionButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

const STATUS = {
    active: { label: 'Active', tone: 'success' },
    offline: { label: 'In use · offline', tone: 'warning' },
    free: { label: 'Not in use', tone: 'secondary' },
    // its activity is over: nothing can be changed any more
    completed: { label: 'Completed', tone: 'success' },
    cancelled: { label: 'Cancelled', tone: 'error' },
    archived: { label: 'Archived', tone: 'secondary' },
};

/** An activity's kiosks: each has its own link and QR code and runs on one device, until it is disconnected here. Their status is live (useKiosks). */
export default function KiosksModal({ activity, kiosks, over, refresh, open, onClose }) {
    const notify = useNotice();
    const confirm = useConfirm();
    const [busy, setBusy] = useState(false);

    const run = async (action) => {
        setBusy(true);
        try {
            notify((await action()).message);
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            await refresh();
            setBusy(false);
        }
    };

    const copy = async (kiosk) => {
        try {
            await navigator.clipboard.writeText(kiosk.url);
            notify(`${kiosk.name} link copied.`);
        } catch {
            notify('The link could not be copied. Please try again.', 'error');
        }
    };

    const disconnect = async (kiosk) => {
        const message = 'It stops on its device, and another device can start it.';
        if (await confirm({ title: `Disconnect ${kiosk.name}?`, message, confirmLabel: 'Disconnect', tone: 'danger' })) {
            run(() => attendanceService.disconnectKiosk(activity.id, kiosk.id));
        }
    };

    const remove = async (kiosk) => {
        if (await confirm({ title: `Delete ${kiosk.name}?`, message: 'Its link and QR code stop working.', confirmLabel: 'Delete', tone: 'danger' })) {
            run(() => attendanceService.deleteKiosk(activity.id, kiosk.id));
        }
    };

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" dismissible labelledBy="kiosksTitle">
            <ModalHeader id="kiosksTitle" title="Kiosks" onClose={onClose} />
            <ModalBody>
                <Typography variant="body2" sx={{ color: 'text.secondary', mb: 1 }}>
                    {over ? 'The activity is over, so its kiosks can no longer be changed.' : 'Each kiosk has its own link and QR code, and runs on one device at a time.'}
                </Typography>
                {kiosks?.length === 0 && <Typography sx={{ py: 3, textAlign: 'center', color: 'text.secondary' }}>No kiosk yet.</Typography>}
                {kiosks?.map((kiosk, index) => (
                    <Box key={kiosk.id} sx={{ py: 1.5, display: 'flex', alignItems: 'center', gap: 1.5, flexWrap: 'wrap', borderTop: index ? 1 : 0, borderColor: 'divider' }}>
                        <Typography sx={{ fontWeight: 600, whiteSpace: 'nowrap' }}>{kiosk.name}</Typography>
                        <StatusChip status={kiosk.status} {...STATUS[kiosk.status]} />
                        {!over && (
                            <Stack direction="row" spacing={1} sx={{ ml: 'auto', alignItems: 'center' }}>
                                <ActionButton onClick={() => copy(kiosk)}>Copy Link</ActionButton>
                                {kiosk.status === 'free' ? (
                                    <ActionButton color="error" disabled={busy} onClick={() => remove(kiosk)}>
                                        Delete
                                    </ActionButton>
                                ) : (
                                    <ActionButton color="error" disabled={busy} onClick={() => disconnect(kiosk)}>
                                        Disconnect
                                    </ActionButton>
                                )}
                            </Stack>
                        )}
                    </Box>
                ))}
            </ModalBody>
            {!over && (
                <ModalFooter>
                    <PrimaryButton
                        disabled={busy || !kiosks}
                        onClick={() => run(() => attendanceService.addKiosk(activity.id))}
                        startIcon={<Icon name="plus" className="h-4 w-4" />}
                    >
                        Add Kiosk
                    </PrimaryButton>
                </ModalFooter>
            )}
        </DialogShell>
    );
}
