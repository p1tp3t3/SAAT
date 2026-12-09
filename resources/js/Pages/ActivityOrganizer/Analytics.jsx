import AnalyticsOverview from '@/Components/Analytics/AnalyticsOverview';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

/**
 * Activity Organizer analytics: attendance at the activities they manage, of every student those activities are
 * open to (all programs, or one picked).
 */
export default function Analytics({
    programs,
    selectedProgram,
    activityCount,
    schoolYears,
    selectedSchoolYear,
    selectedSemester,
    selectedPeriod,
    selectedDateFrom,
    selectedDateTo,
    ...analytics
}) {
    const term = { schoolYears, selectedSchoolYear, selectedSemester, selectedPeriod, selectedDateFrom, selectedDateTo };
    const program = programs.find((item) => item.id === selectedProgram);
    const subtitle = `${activityCount} ${activityCount === 1 ? 'activity' : 'activities'} you manage · ${program ? program.abbreviation : 'all programs'}`;

    return (
        <>
            <PageMeta title="Reports - Analytics" />
            <PageHeader title="Reports - Analytics" subtitle={subtitle} />
            <ReportFilterBar savedType="analytics" {...term} programs={programs} selectedProgram={selectedProgram} programKey="program" />

            <AnalyticsOverview {...analytics} studentHref={(student) => route('students.profile', { user: student.id, tab: 'analytics' })} />
        </>
    );
}
