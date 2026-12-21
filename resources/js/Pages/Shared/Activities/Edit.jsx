import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import ActivityWizard from '@/Components/Forms/ActivityWizard';
import PageHeader from '@/Components/Others/PageHeader';

export default function Edit({ activity, programs, kiosks, scheduleActivities }) {
    return (
        <>
            <PageMeta title={`${activity.title} - Edit`} />
            <PageHeader
                title={`${activity.title} - Edit`}
                subtitle="Change this schedule's details, time and location"
                action={<BackButton href={route('admin.activities.show', activity.id)} />}
            />

            <ActivityWizard
                activity={activity}
                programs={programs}
                kiosks={kiosks}
                scheduleActivities={scheduleActivities}
                variant="edit"
                cancelHref={route('admin.activities.show', activity.id)}
            />
        </>
    );
}
