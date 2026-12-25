import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import KioskTable from '@/Components/Lists/KioskTable';
import KioskAttendanceModal from '@/Components/Modals/KioskAttendanceModal';
import KioskLocationModal from '@/Components/Modals/KioskLocationModal';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Providers/ConfirmProvider';
import { useNotice } from '@/Providers/NoticeProvider';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { router, usePage, usePoll } from '@inertiajs/react';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** Kiosk Management: the organizer's own kiosks, used at all of their activities. today: the activities they show today; place: where (its check-in area);
 * seesAttendance: a kiosk's code opens its attendance log (not for administrators). An activity organizer's include the administrators' kiosks.
 * Administrators only look at the organizers' kiosks and can disconnect them: they cannot add, delete or copy the link of one. */
export default function Index({ kiosks, today, place, seesAttendance }) {
    const notify = useNotice();
    const admin = usePage().props.auth.user.is_admin;
    const confirm = useConfirm();
    const [busy, setBusy] = useState(false);
    const [locatedId, setLocatedId] = useState(null);
    const located = kiosks.find((kiosk) => kiosk.id === locatedId && kiosk.location) ?? null;
    const [opened, setOpened] = useState(null);
    const [mapOpen, setMapOpen] = useState(false);

    // their status and where they are
    usePoll(5000, { only: ['kiosks', 'today', 'place'] });

    const run = async (action) => {
        setBusy(true);
        try {
            notify((await action()).message);
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            router.reload({ only: ['kiosks'], onFinish: () => setBusy(false) });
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

    const add = async () => {
        const message = 'It works at all of your activities. Open its link on the device at the venue to start it.';
        if (await confirm({ title: 'Add a kiosk?', message, confirmLabel: 'Add Kiosk' })) {
            run(() => attendanceService.addKiosk());
        }
    };

    const disconnect = async (kiosk) => {
        const message = 'It stops on its device, and another device can start it.';
        if (await confirm({ title: `Disconnect ${kiosk.name}?`, message, confirmLabel: 'Disconnect', tone: 'danger' })) {
            run(() => attendanceService.disconnectKiosk(kiosk.key));
        }
    };

    const remove = async (kiosk) => {
        if (await confirm({ title: `Delete ${kiosk.name}?`, message: 'Its link stops working.', confirmLabel: 'Delete', tone: 'danger' })) {
            run(() => attendanceService.deleteKiosk(kiosk.key));
        }
    };

    return (
        <>
            <PageMeta title="Kiosk Management" />
            <PageHeader
                title="Kiosk Management"
                subtitle={admin ? "The organizers' kiosks: view them, or disconnect one" : 'Your kiosks work at all of your activities'}
                action={
                    <>
                        <SecondaryButton startIcon={<Icon name="location" className="h-4 w-4" />} onClick={() => setMapOpen(true)}>
                            Kiosk Map
                        </SecondaryButton>
                        {!admin && (
                            <PrimaryButton disabled={busy} startIcon={<Icon name="plus" className="h-4 w-4" />} onClick={add}>
                                Add Kiosk
                            </PrimaryButton>
                        )}
                    </>
                }
            />

            <KioskTable
                list={kiosks}
                busy={busy}
                filter={
                    !admin && (
                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                            {today.length ? (
                                <>
                                    Your activities today: <strong>{today.join(', ')}</strong>
                                </>
                            ) : (
                                'You have no activity today.'
                            )}
                        </Typography>
                    )
                }
                onOpen={seesAttendance ? setOpened : undefined}
                onLocate={(kiosk) => setLocatedId(kiosk.id)}
                onCopy={admin ? undefined : copy}
                onDisconnect={disconnect}
                onDelete={admin ? undefined : remove}
            />

            <KioskAttendanceModal kiosk={opened} onClose={() => setOpened(null)} />
            <KioskLocationModal kiosk={located} place={place} onClose={() => setLocatedId(null)} />
            {/* all of them: their pins move as their devices send where they are (the list is refreshed every 5 seconds) */}
            <KioskLocationModal kiosks={mapOpen ? kiosks : null} place={place} onClose={() => setMapOpen(false)} />
        </>
    );
}
