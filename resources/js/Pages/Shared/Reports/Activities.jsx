import ActivityReportTable from '@/Components/Lists/ActivityReportTable';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

export default function Activities({ activities, isAdmin, programs, filters, ...term }) {
    return (
        <>
            <PageMeta title="Reports - Activities" />
            <PageHeader title="Reports - Activities" subtitle={`Activities for ${isAdmin ? 'all activity organizers' : 'your organization'}`} />
            <ReportFilterBar {...term} programs={programs} selectedProgram={filters.program_id ?? null} />
            <ActivityReportTable list={activities} empty="No activities found for this scope." />
        </>
    );
}
