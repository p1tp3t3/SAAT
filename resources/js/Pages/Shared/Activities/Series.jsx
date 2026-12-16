import ActionButton from '@/Components/Buttons/ActionButton';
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

const buttonSx = { px: 2.5, py: 1, fontSize: '0.875rem' };

/**
 * A reusable activity (ActivitySeriesController): its schedules, each time it is held, the latest first. A new schedule is filled
 * in from the latest one; ?new=1 opens its form (&date=Y-m-d: on that date). Archived once it is no longer used.
 */
export default function Series({ series, activities, programs, scheduleActivities }) {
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
                action={
                    <>
                        {series.can_manage && series.archived && (
                            <ActionButton
                                color="primary"
                                icon={<Icon name="restore" className="h-4 w-4" />}
                                loading={restoring}
                                loadingText="Restoring..."
                                onClick={async () => {
                                    setRestoring(true);
                                    await restore(series.id);
                                    setRestoring(false);
                                }}
                                sx={buttonSx}
                            >
                                Restore
                            </ActionButton>
                        )}
                        {usable && (
                            <>
                                <PrimaryButton startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={() => setModal({ activity: null })}>
                                    New Schedule
                                </PrimaryButton>
                                <ActionButton color="secondary" onClick={() => setRenaming(true)} sx={buttonSx}>
                                    Edit
                                </ActionButton>
                                {/* one or the other: with attendance records it is archived, without it is deleted */}
                                {series.attendances_count > 0 ? (
                                    <ActionButton
                                        color="info"
                                        icon={<Icon name="archive" className="h-4 w-4" />}
                                        onClick={() => setAction({ type: 'archive', series })}
                                        sx={buttonSx}
                                    >
                                        Archive
                                    </ActionButton>
                                ) : (
                                    <ActionButton
                                        color="error"
                                        icon={<Icon name="trash" className="h-4 w-4" />}
                                        onClick={() => setAction({ type: 'delete', series })}
                                        sx={buttonSx}
                                    >
                                        Delete
                                    </ActionButton>
                                )}
                            </>
                        )}
                        {/* analytics are the activity organizer's / program head's who run it, not the administrator's */}
                        {series.can_manage && !auth.user.is_admin && (
                            <ActionButton
                                color="secondary"
                                icon={<Icon name="chart" className="h-4 w-4" />}
                                href={route('admin.activities.series.analytics', series.id)}
                                sx={buttonSx}
                            >
                                Analytics
                            </ActionButton>
                        )}
                        <BackButton href={route('admin.activities.index')} />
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
                scheduleActivities={scheduleActivities}
            />
            <SeriesFormModal show={renaming} onClose={() => setRenaming(false)} series={series} />
            <DeleteScheduleModal activity={deleting} onClose={() => setDeleting(null)} />
            <SeriesActionModal action={action} onClose={() => setAction(null)} />
        </>
    );
}
