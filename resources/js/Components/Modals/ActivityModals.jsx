import ActivityWizard from '@/Components/Forms/ActivityWizard';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import TextInput from '@/Components/Inputs/TextInput';
import ConfirmDialog from '@/Components/Modals/ConfirmDialog';
import DialogShell, { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { useNotice } from '@/Providers/NoticeProvider';
import { activityService } from '@/Services/Activity/ActivityService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { checkForm, required } from '@/utils/validation';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export { targetLabel, ucfirst } from '@/utils/format';

/**
 * Create an activity, or change its title (series): the title is all it has, the rest is set in its schedules. A new one opens its
 * page, to add them (date: picked on the calendar, starts its first schedule on it).
 */
export function SeriesFormModal({ show, onClose, series = null, date = null }) {
    const form = useServiceForm({ title: '' });
    const notify = useNotice();

    useEffect(() => {
        if (show) {
            form.clearErrors();
            form.setData({ title: series?.title ?? '' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, series]);

    const submit = async (event) => {
        event.preventDefault();
        if (!checkForm(form, { title: required('activity title') })) return;

        await form.submit(() => (series ? activityService.updateSeries(series.id, form.data) : activityService.createSeries(form.data)), {
            onSuccess: (data) => {
                onClose();
                if (series) {
                    router.reload({ preserveScroll: true });
                } else {
                    // a date picked on the calendar: straight to its first schedule's page, on that date
                    router.visit(date ? route('activities.series.schedules.create', { series: data.series.id, date }) : route('activities.series.show', data.series.id));
                }
            },
            onError: (fieldErrors, failure) => notify(submitErrorMessage(fieldErrors, failure), 'error'),
        });
    };

    return (
        <DialogShell show={show} onClose={form.processing ? undefined : onClose} maxWidth="sm" labelledBy="seriesFormModalTitle">
            <ModalHeader id="seriesFormModalTitle" title={series ? 'Edit Activity' : 'Create Activity'} onClose={onClose} />
            <ModalForm onSubmit={submit} noValidate busy={form.processing}>
                <ModalBody>
                    <TextInput
                        id="activityTitle"
                        label="Activity Title"
                        required
                        autoFocus
                        value={form.data.title}
                        onChange={(event) => form.setData('title', event.target.value)}
                        error={form.errors.title}
                        helperText={series ? undefined : 'You add its schedules next.'}
                        sx={{ mt: 1 }}
                    />
                </ModalBody>
                <ModalFooter>
                    <PrimaryButton type="submit" loading={form.processing} loadingText="Saving...">
                        {series ? 'Save Changes' : 'Create Activity'}
                    </PrimaryButton>
                </ModalFooter>
            </ModalForm>
        </DialogShell>
    );
}

/**
 * The form of a schedule (ActivityWizard), on the activity's page: to edit one (activity), or a new one of series, filled in from
 * its latest one (latest) and starting on initialDate. The header and buttons stay in view; the form scrolls between them.
 */
export function ActivityListModal({ show, onClose, activity, programs, kiosks, scheduleActivities, initialDate = null, series = null, latest = null }) {
    return (
        <DialogShell show={show} onClose={onClose} maxWidth="lg" fixedHeight={1000} labelledBy="activityModalTitle">
            {/* key remounts the wizard so each opening starts fresh */}
            <ActivityWizard
                key={activity?.id ?? `new-${initialDate ?? ''}`}
                activity={activity}
                initialDate={initialDate}
                series={series}
                latest={latest}
                programs={programs}
                kiosks={kiosks}
                scheduleActivities={scheduleActivities}
                onCancel={onClose}
                onSaved={onClose}
                variant="list"
                title={activity ? `Edit Schedule: ${activity.schedule_title}` : `New Schedule: ${series?.title ?? ''}`}
                titleId="activityModalTitle"
            />
        </DialogShell>
    );
}

/**
 * Edit wizard in the modal on the activity details page.
 */
export function ActivityEditModal({ show, onClose, activity, programs, kiosks, scheduleActivities }) {
    return (
        <DialogShell show={show} onClose={onClose} maxWidth="lg" fixedHeight={1000} labelledBy="activityEditModalTitle">
            <ActivityWizard
                activity={activity}
                programs={programs}
                kiosks={kiosks}
                scheduleActivities={scheduleActivities}
                onCancel={onClose}
                onSaved={onClose}
                variant="list"
                title={`Edit Schedule: ${activity.schedule_title}`}
                titleId="activityEditModalTitle"
            />
        </DialogShell>
    );
}

/** Deletes a schedule without attendance records (one with records is kept). From its own page, goes back to its activity. */
export function DeleteScheduleModal({ activity, onClose }) {
    const [busy, setBusy] = useState(false);
    const notify = useNotice();

    const confirm = async () => {
        setBusy(true);
        try {
            const data = await activityService.remove(activity.id);
            onClose();
            notify(data.message);
            if (route().current('activities.show')) {
                router.visit(route('activities.series.show', activity.series_id));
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
        <ConfirmDialog open={!!activity} title="Delete schedule" confirmLabel="Delete Schedule" tone="danger" onConfirm={confirm} onClose={onClose} busy={busy}>
            Are you sure you want to delete <strong>{activity?.schedule_title}</strong> ({activity?.schedule_no}) of <strong>{activity?.title}</strong>? It has no attendance
            records. This action cannot be undone.
        </ConfirmDialog>
    );
}

/**
 * Archives a reusable activity that is no longer used, or deletes one without attendance records.
 * action: { type: 'archive' | 'delete', series } (null: closed). From its own page, goes back to the list.
 */
export function SeriesActionModal({ action, onClose }) {
    const [busy, setBusy] = useState(false);
    const notify = useNotice();
    const series = action?.series;
    const archives = action?.type === 'archive';

    const confirm = async () => {
        setBusy(true);
        try {
            const data = await (archives ? activityService.archiveSeries(series.id) : activityService.removeSeries(series.id));
            onClose();
            notify(data.message);
            if (route().current('activities.series.show')) {
                router.visit(route('activities.index'));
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
            open={!!action}
            title={archives ? 'Archive activity' : 'Delete activity'}
            confirmLabel={archives ? 'Archive Activity' : 'Delete Activity'}
            tone={archives ? 'primary' : 'danger'}
            onConfirm={confirm}
            onClose={onClose}
            busy={busy}
        >
            {archives ? (
                <>
                    Archive <strong>{series?.title}</strong> if it is no longer used. It is hidden with all its schedules, also the upcoming ones, and takes no attendance. Its
                    records stay in the reports and attendance history. You can restore it from the Archived tab.
                </>
            ) : (
                <>
                    Are you sure you want to delete <strong>{series?.title}</strong> and all its schedules? It has no attendance records. This action cannot be undone.
                </>
            )}
        </ConfirmDialog>
    );
}

/** Restores an archived activity; resolves once the page has asked for its new data. */
export function useRestoreSeries() {
    const notify = useNotice();

    return async (seriesId) => {
        try {
            const data = await activityService.restoreSeries(seriesId);
            notify(data.message);
            router.reload({ preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        }
    };
}
