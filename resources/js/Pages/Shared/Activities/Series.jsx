import ActionButton from '@/Components/Buttons/ActionButton';
import MoreActions from '@/Components/Buttons/MoreActions';
import BackButton from '@/Components/Buttons/BackButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SeriesScheduleTable from '@/Components/Lists/SeriesScheduleTable';
import { ActivityListModal, DeleteScheduleModal, SeriesActionModal, SeriesFormModal, useRestoreSeries } from '@/Components/Modals/ActivityModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { router, usePage } from '@inertiajs/react';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

/**
 * A reusable activity (ActivitySeriesController): its schedules, each time it is held, the latest first. A new schedule is filled
 * in from the latest one; ?new=1 opens its form (&date=Y-m-d: on that date). Archived once it is no longer used.
 */
export default function Series({ series, activities, programs, kiosks, scheduleActivities }) {
    const { auth } = usePage().props;
    const usable = series.can_manage && !series.archived;
    // the form: { activity } to edit a schedule, { activity: null } for a new one
    const [modal, setModal] = useState(null);
    const [renaming, setRenaming] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const [action, setAction] = useState(null);
    const [restoring, setRestoring] = useState(false);
    const restore = useRestoreSeries();

    useEffect(() => {
        const query = new URLSearchParams(window.location.search);
        if (!query.has('new')) return;
        const date = query.get('date');
        if (usable) setModal({ activity: null, date: /^\d{4}-\d{2}-\d{2}$/.test(date ?? '') ? date : null });
        // once: not again on a reload
        router.replace({ url: window.location.pathname, preserveState: true, preserveScroll: true });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            <PageMeta title={series.title} />
            <PageHeader
                title={series.title}
                subtitle="The schedules of this activity"
                action={
                    <>
                        {series.can_manage && series.archived && (
                            <ActionButton
                                icon={<Icon name="restore" className="h-4 w-4" />}
                                loading={restoring}
                                loadingText="Restoring..."
                                onClick={async () => {
                                    setRestoring(true);
                                    await restore(series.id);
                                    setRestoring(false);
                                }}
                            >
                                Restore
                            </ActionButton>
                        )}
                        <BackButton href={route('activities.index')} />
                        <MoreActions
                            items={[
                                // analytics are the activity organizer's / program head's who run it, not the administrator's
                                series.can_manage && !auth.user.is_admin && { label: 'Analytics', icon: 'chart', href: route('activities.series.analytics', series.id) },
                                usable && { label: 'Edit activity', icon: 'pencil', onClick: () => setRenaming(true) },
                                // one or the other: with attendance records it is archived, without it is deleted
                                usable &&
                                    (series.attendances_count > 0
                                        ? { label: 'Archive activity', icon: 'archive', danger: true, onClick: () => setAction({ type: 'archive', series }) }
                                        : { label: 'Delete activity', icon: 'trash', danger: true, onClick: () => setAction({ type: 'delete', series }) }),
                            ]}
                        />
                        {usable && (
                            <>
                                {/* the page's main action, last */}
                                <PrimaryButton startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={() => setModal({ activity: null })}>
                                    New Schedule
                                </PrimaryButton>
                            </>
                        )}
                    </>
                }
            />

            {series.archived && (
                <Alert severity="info" sx={{ mb: 3 }}>
                    This activity was archived on {series.archived_at}. Its schedules are hidden and take no attendance; their records stay in the reports and history. Restore it
                    to use it again.
                </Alert>
            )}

            <FlashMessages keys={['success']} />

            <Typography variant="body2" sx={{ mb: 2, color: 'text.secondary' }}>
                Activity No.{' '}
                <Box component="strong" sx={{ color: 'text.primary' }}>
                    {series.activity_number}
                </Box>
                {series.organizer && ` · ${series.organizer.name}`}
            </Typography>

            <SeriesScheduleTable
                list={activities}
                archived={series.archived}
                showAttended={!auth.user.is_admin}
                onEdit={(activity) => setModal({ activity })}
                onDelete={setDeleting}
            />

            <ActivityListModal
                show={!!modal}
                onClose={() => setModal(null)}
                activity={modal?.activity ?? null}
                series={modal && !modal.activity ? series : null}
                latest={activities[0] ?? null}
                initialDate={modal?.date ?? null}
                programs={programs}
                kiosks={kiosks}
                scheduleActivities={scheduleActivities}
            />
            <SeriesFormModal show={renaming} onClose={() => setRenaming(false)} series={series} />
            <DeleteScheduleModal activity={deleting} onClose={() => setDeleting(null)} />
            <SeriesActionModal action={action} onClose={() => setAction(null)} />
        </>
    );
}
