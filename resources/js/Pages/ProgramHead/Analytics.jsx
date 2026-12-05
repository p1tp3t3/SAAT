import AnalyticsOverview from '@/Components/Analytics/AnalyticsOverview';
import ProgramPicker, { programLabel } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head analytics: attendance over time, by year level and by program, the rolling average analysis,
 * and the students with the lowest attendance, for the programs they hold.
 */
export default function Analytics({ programs, selectedProgram, ...analytics }) {
    return (
        <>
            <PageMeta title="Analytics" />
            <PageHeader
                title="Analytics"
                subtitle={`Attendance analytics of ${programLabel(programs, selectedProgram)}`}
                action={<ProgramPicker programs={programs} selected={selectedProgram} />}
            />

            <AnalyticsOverview {...analytics} studentHref={(student) => route('students.profile', { user: student.id, tab: 'analytics' })} />
        </>
    );
}
