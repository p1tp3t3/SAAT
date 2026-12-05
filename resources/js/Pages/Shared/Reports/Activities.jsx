import ActivityReportTable from '@/Components/Lists/ActivityReportTable';
import { TermPicker } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';

export default function Activities({ activities, isAdmin, schoolYears, selectedSchoolYear, selectedSemester }) {
    return (
        <>
            <PageMeta title="Reports - Activities" />
            <PageHeader title="Reports" subtitle={`Activities for ${isAdmin ? 'all activity organizers' : 'your organization'}`} />
            <ActivityReportTable
                list={activities}
                empty="No activities found for this scope."
                filter={<TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />}
            />
        </>
    );
}
