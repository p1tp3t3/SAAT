import ActivityReportTable from '@/Components/Lists/ActivityReportTable';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pickFilters } from '@/Components/Inputs/ProgramPicker';
import Button from '@mui/material/Button';

export default function Activities({ activities, isAdmin, programs, filters, ...term }) {
    return (
        <>
            <PageMeta title="Reports - Activities" />
            <PageHeader
                title="Reports - Activities"
                subtitle={`Activities for ${isAdmin ? 'all activity organizers' : route().current('program-head.*') ? 'your programs' : 'your organization'}`}
            />
            <ReportFilterBar savedType="activities" {...term} programs={programs} selectedProgram={filters.program_id ?? null} />
            <ActivityReportTable
                list={activities}
                empty="No activities found for this scope."
                // one status only (from a card of the Summary)
                title={filters.status ? `${filters.status[0].toUpperCase()}${filters.status.slice(1)} Activities` : undefined}
                action={
                    filters.status && (
                        <Button size="small" onClick={() => pickFilters({ status: '' })}>
                            Show all
                        </Button>
                    )
                }
            />
        </>
    );
}
