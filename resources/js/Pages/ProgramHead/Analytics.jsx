import AnalyticsOverview from '@/Components/Analytics/AnalyticsOverview';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import { programLabel } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Program Head analytics: attendance over time, by year level and by program, the rolling average analysis,
 * and the students with the lowest attendance, for the programs they hold.
 */
export default function Analytics({
    programs,
    selectedProgram,
    schoolYears,
    selectedSchoolYear,
    selectedSemester,
    selectedPeriod,
    selectedDateFrom,
    selectedDateTo,
    ...analytics
}) {
    const term = { schoolYears, selectedSchoolYear, selectedSemester, selectedPeriod, selectedDateFrom, selectedDateTo };
    return (
        <>
            <PageMeta title="Reports - Analytics" />
            <PageHeader title="Reports - Analytics" subtitle={`Attendance analytics of ${programLabel(programs, selectedProgram)}`} />
            <ReportFilterBar
                savedType="analytics"
                {...term}
                programs={programs.length > 1 ? programs : undefined}
                selectedProgram={selectedProgram}
                programKey="program"
                programAllLabel={`All programs (${programs.map((program) => program.abbreviation).join(', ')})`}
            />

            <AnalyticsOverview {...analytics} studentHref={(student) => route('students.profile', { user: student.id, tab: 'analytics' })} />
        </>
    );
}
