import BackButton from '@/Components/Buttons/BackButton';
import ActivityWizard from '@/Components/Forms/ActivityWizard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * A new schedule of an activity, on its own page (ActivitySeriesController::createSchedule): filled in from its latest
 * schedule (latest), starting on initialDate when one was picked on the calendar. Saving goes back to the activity.
 */
export default function Create({ series, latest, initialDate, programs, kiosks, scheduleActivities }) {
    const back = route('activities.series.show', series.id);

    return (
        <>
            <PageMeta title={`${series.title} - New Schedule`} />
            <PageHeader title={`New Schedule: ${series.title}`} subtitle="When and where it is held, and who it is for" action={<BackButton href={back} />} />

            <ActivityWizard
                series={series}
                latest={latest}
                initialDate={initialDate}
                programs={programs}
                kiosks={kiosks}
                scheduleActivities={scheduleActivities}
                variant="edit"
                cancelHref={back}
            />
        </>
    );
}
