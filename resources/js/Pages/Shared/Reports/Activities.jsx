import ActivityReportTable from '@/Components/Lists/ActivityReportTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import ReportTabs from '@/Components/Others/ReportTabs';

export default function Activities({ activities, isAdmin }) {
    return (
        <>
            <PageMeta title="Reports - Activities" />
            <PageHeader title="Reports" subtitle={`Activities for ${isAdmin ? 'all activity managers' : 'your organization'}`} />
            <ReportTabs />
            <ActivityReportTable list={activities} empty="No activities found for this scope." />
        </>
    );
}
