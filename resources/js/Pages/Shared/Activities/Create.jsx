import BackButton from '@/Components/Buttons/BackButton';
import ActivityWizard from '@/Components/Forms/ActivityWizard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * The full-page create form (the empty activity list links here; ?date= starts it on a date): the same three steps
 * as the list's create modal (details, schedule with the calendar of other activities, location).
 */
export default function Create({ programs, scheduleActivities = [], initialDate = null }) {
    return (
        <>
            <PageMeta title="Create Activity" />
            <PageHeader title="Create New Activity" subtitle="Set up a new school activity or event" action={<BackButton href={route('admin.activities.index')} />} />

            <ActivityWizard programs={programs} scheduleActivities={scheduleActivities} initialDate={initialDate} variant="edit" cancelHref={route('admin.activities.index')} />
        </>
    );
}
