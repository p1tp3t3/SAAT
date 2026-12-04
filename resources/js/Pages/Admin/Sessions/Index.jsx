import SessionTable from '@/Components/Lists/SessionTable';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import { useNotice } from '@/Components/Others/NoticeProvider';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { sessionService } from '@/Services/Session/SessionService';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Session management (administrators): participants are signed in on one device at a time. Their signed-in
 * devices, when each session expires (unused for the session lifetime), and a participant who could not sign in
 * on a new one and asked is marked "Asked to sign out".
 * Signing out ends their sessions everywhere.
 */
export default function Index({ sessions }) {
    const notify = useNotice();
    // the row being signed out (confirm first)
    const [revoking, setRevoking] = useState(null);
    const [busy, setBusy] = useState(false);

    const revoke = async () => {
        setBusy(true);
        try {
            const data = await sessionService.revoke(revoking.user.id);
            notify(data.message);
        } catch (error) {
            notify(error.message, 'error');
        } finally {
            setBusy(false);
            setRevoking(null);
            router.reload({ preserveScroll: true });
        }
    };

    return (
        <>
            <PageMeta title="Sessions" />
            <PageHeader title="Session Management" subtitle="Participants can be signed in on one device at a time" />

            <SessionTable list={sessions} onSignOut={setRevoking} />

            <ConfirmDialog open={!!revoking} title="Sign out participant" confirmLabel="Sign Out" onConfirm={revoke} onClose={() => setRevoking(null)} busy={busy}>
                Sign <strong>{revoking?.user.name}</strong> out of every device? They can then sign in again on one device.
                {revoking?.asked && ' They asked for this from a new device; make sure it is really them.'}
            </ConfirmDialog>
        </>
    );
}
