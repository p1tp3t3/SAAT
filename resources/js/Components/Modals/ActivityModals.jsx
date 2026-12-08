import ActivityWizard from '@/Components/Forms/ActivityWizard';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import DialogShell from '@/Components/Modals/DialogShell';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { activityService } from '@/Services/Activity/ActivityService';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export { targetLabel, ucfirst } from '@/utils/format';

/**
 * Create / edit wizard in the modal used by the activity list.
 * The header and buttons stay in view; the form scrolls between them. initialDate: a new activity starts on it.
 */
export function ActivityListModal({ show, onClose, activity, programs, scheduleActivities, initialDate = null }) {
    return (
        <DialogShell show={show} onClose={onClose} maxWidth="lg" fixedHeight={1000} labelledBy="activityModalTitle">
            {/* key remounts the wizard so each opening starts fresh */}
            <ActivityWizard
                key={activity?.id ?? `new-${initialDate ?? ''}`}
                activity={activity}
                initialDate={initialDate}
                programs={programs}
                scheduleActivities={scheduleActivities}
                onCancel={onClose}
                onSaved={onClose}
                variant="list"
                title={activity ? 'Edit Activity' : 'Create Activity'}
                titleId="activityModalTitle"
            />
        </DialogShell>
    );
}

/**
 * Edit wizard in the modal on the activity details page.
 */
export function ActivityEditModal({ show, onClose, activity, programs, scheduleActivities }) {
    return (
        <DialogShell show={show} onClose={onClose} maxWidth="lg" fixedHeight={1000} labelledBy="activityEditModalTitle">
            <ActivityWizard
                activity={activity}
                programs={programs}
                scheduleActivities={scheduleActivities}
                onCancel={onClose}
                onSaved={onClose}
                variant="list"
                title="Edit Activity"
                titleId="activityEditModalTitle"
            />
        </DialogShell>
    );
}

/**
 * Delete an activity through ActivityService, or archive it when it has attendance records (they are kept for
 * reports and history). From its details page, goes back to the list.
 */
export function DeleteActivityModal({ activity, onClose }) {
    const [busy, setBusy] = useState(false);
    const notify = useNotice();
    const records = Number(activity?.attendances_count ?? 0);
    const archives = records > 0;

    const confirm = async () => {
        setBusy(true);
        try {
            const data = await activityService.remove(activity.id);
            onClose();
            notify(data.message);
            if (route().current('admin.activities.show')) {
                router.visit(route('admin.activities.index'));
            } else {
                router.reload({ preserveScroll: true });
            }
        } catch (error) {
            onClose();
            notify(error.message, 'error');
        } finally {
            setBusy(false);
        }
    };

    return (
        <ConfirmDialog
            open={!!activity}
            title={archives ? 'Archive activity' : 'Delete activity'}
            confirmLabel={archives ? 'Archive Activity' : 'Delete Activity'}
            tone={archives ? 'primary' : 'danger'}
            onConfirm={confirm}
            onClose={onClose}
            busy={busy}
        >
            {archives ? (
                <>
                    <strong>{activity?.title}</strong> has {records} attendance {records === 1 ? 'record' : 'records'}, so it will be <strong>archived</strong> instead of deleted:
                    hidden from the activity lists and closed to attendance, while its records stay in the reports and attendance history. You can restore it from the Archived tab.
                </>
            ) : (
                <>
                    Are you sure you want to delete <strong>{activity?.title ?? 'this activity'}</strong>? It has no attendance records. This action cannot be undone.
                </>
            )}
        </ConfirmDialog>
    );
}
