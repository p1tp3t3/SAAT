import ParticipationTable from '@/Components/Lists/ParticipationTable';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import ReportTabs from '@/Components/Others/ReportTabs';

export default function Participation({ users, isAdmin }) {
    return (
        <>
            <PageMeta title="Reports - Participation" />
            <PageHeader title="Reports" subtitle={`Users participating in ${isAdmin ? 'all activities' : 'your activities'}`} />
            <ReportTabs />
            <ParticipationTable list={users} empty="No participation data found for this scope." showAnalytics={!isAdmin} />
        </>
    );
}
