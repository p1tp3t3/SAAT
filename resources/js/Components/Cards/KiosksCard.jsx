import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import KioskLocationModal from '@/Components/Modals/KioskLocationModal';
import ContentCard from '@/Components/Others/ContentCard';
import Icon from '@/Components/Others/Icon';
import { KioskPin } from '@/Components/Others/StandbyKiosks';
import StatusChip from '@/Components/Others/StatusChip';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

export const KIOSK_STATUS = {
    active: { label: 'Active', tone: 'success' },
    offline: { label: 'In use · offline', tone: 'warning' },
    free: { label: 'Not in use', tone: 'secondary' },
    // its activity is over: nothing can be changed any more
    completed: { label: 'Completed', tone: 'success' },
    cancelled: { label: 'Cancelled', tone: 'error' },
    archived: { label: 'Archived', tone: 'secondary' },
};

/**
 * An activity's kiosks: each has its own link and QR code and runs on one device, until it is disconnected here.
 * live: useKiosks. */
export default function KiosksCard({ activity, live }) {
    const { kiosks, over, refresh } = live;
    const notify = useNotice();
    const confirm = useConfirm();
    const { auth } = usePage().props;
    const [busy, setBusy] = useState(false);
    // the kiosk shown on the map (only organizers get where it is), at the place of the day they are for
    const [locatedId, setLocatedId] = useState(null);
    const located = kiosks?.find((kiosk) => kiosk.id === locatedId && kiosk.location) ?? null;
    const place = (activity.separate_locations && activity.schedule?.find((day) => day.slot === live.slot)) || activity;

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
        <ContentCard
            subtitle={over ? 'The activity is over, so its kiosks can no longer be changed.' : 'Each kiosk has its own link and QR code, and runs on one device at a time.'}
            action={
                !over && (
                    <PrimaryButton
                        disabled={busy || !kiosks}
                        onClick={() => run(() => attendanceService.addKiosk(activity.id))}
                        startIcon={<Icon name="plus" className="h-4 w-4" />}
                        sx={{ whiteSpace: 'nowrap', flexShrink: 0 }}
                    >
                        Add Kiosk
                    </PrimaryButton>
                )
            }
        >
            {kiosks?.length === 0 && (
                <Typography sx={{ py: 3, textAlign: 'center', color: 'text.secondary' }}>
                    {over ? 'It had no kiosk.' : 'No kiosk yet. Add one to show students a QR code.'}
                </Typography>
            )}
            {kiosks?.map((kiosk, index) => (
                <Box key={kiosk.id} sx={{ py: 1.5, display: 'flex', alignItems: 'center', gap: 1.5, borderTop: index ? 1 : 0, borderColor: 'divider' }}>
                    {/* the color of its pin on the map */}
                    <KioskPin color={kiosk.color} />
                    <Box>
                        <Typography sx={{ fontWeight: 600, whiteSpace: 'nowrap' }}>{kiosk.code}</Typography>
                        {kiosk.added_at && (
                            <Typography variant="caption" component="div" sx={{ color: 'text.secondary' }}>
                                Added {kiosk.added_at} · {kiosk.added_ago}
                            </Typography>
                        )}
                    </Box>
                    <StatusChip status={kiosk.status} {...KIOSK_STATUS[kiosk.status]} />
                    <Box sx={{ ml: 'auto', flexShrink: 0 }}>
                        <RowActions
                            actions={[
                                {
                                    label: kiosk.location ? 'View Location' : 'No location yet',
                                    icon: 'location',
                                    disabled: !kiosk.location,
                                    hidden: auth.user.is_admin || (over && !kiosk.location),
                                    onClick: () => setLocatedId(kiosk.id),
                                },
                                { label: 'Copy Link', icon: 'copy', hidden: over, onClick: () => copy(kiosk) },
                                { label: 'Delete', icon: 'trash', danger: true, disabled: busy, hidden: over || kiosk.status !== 'free', onClick: () => remove(kiosk) },
                                { label: 'Disconnect', icon: 'x', danger: true, disabled: busy, hidden: over || kiosk.status === 'free', onClick: () => disconnect(kiosk) },
                            ]}
                        />
                    </Box>
                </Box>
            ))}
            <KioskLocationModal kiosk={located} place={place} onClose={() => setLocatedId(null)} />
        </ContentCard>
    );
}
