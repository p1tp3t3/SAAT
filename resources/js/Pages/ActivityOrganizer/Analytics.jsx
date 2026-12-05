import AnalyticsOverview from '@/Components/Analytics/AnalyticsOverview';
import ProgramPicker from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Activity Organizer analytics: attendance at the activities they manage, of every student those activities are
 * open to (all programs, or one picked).
 */
export default function Analytics({ programs, selectedProgram, activityCount, ...analytics }) {
    const program = programs.find((item) => item.id === selectedProgram);
    const subtitle = `${activityCount} ${activityCount === 1 ? 'activity' : 'activities'} you manage · ${program ? program.abbreviation : 'all programs'}`;

    return (
        <>
            <PageMeta title="Analytics" />
            <PageHeader title="Analytics" subtitle={subtitle} action={<ProgramPicker programs={programs} selected={selectedProgram} allLabel="All programs" />} />

            <AnalyticsOverview {...analytics} studentHref={(student) => route('students.profile', { user: student.id, tab: 'analytics' })} />
        </>
    );
}
