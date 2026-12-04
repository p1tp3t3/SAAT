import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import DetailGrid from '@/Components/Cards/DetailGrid';
import MetricTile from '@/Components/Cards/MetricTile';
import ActivityLinkList from '@/Components/Lists/ActivityLinkList';
import EnrollmentHistory from '@/Components/Lists/EnrollmentHistory';
import ContentCard from '@/Components/Others/ContentCard';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageHeader from '@/Components/Others/PageHeader';
import Alert from '@mui/material/Alert';
import AlertTitle from '@mui/material/AlertTitle';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';

export default function Show({ user, organizedCount, organizedActivities, eligibleActivitiesCount, attendancesCount, roles, programs, enrollments, semesters, yearLevels }) {
    return (
        <>
            <PageMeta title={user.name} />
            <PageHeader title={user.name} subtitle={user.email} action={<BackButton href={route('admin.users.index')} />} />

            <FlashMessages keys={['success']} />

            <Box sx={{ mb: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', md: 'repeat(2, 1fr)' } }}>
                <ContentCard title="User Information">
                    <DetailGrid
                        columns={1}
                        items={[
                            { label: 'Name', value: user.name },
                            { label: 'Email', value: user.email },
                            { label: 'Joined', value: user.joined },
                            { label: 'Last Updated', value: user.updated },
                        ]}
                    />
                </ContentCard>

                <ContentCard title="Roles">
                    <Stack spacing={1.5}>
                        {user.roles.length ? (
                            user.roles.map((role) => (
                                <Alert key={role.id} severity="info" icon={false}>
                                    <AlertTitle sx={{ mb: 0, fontWeight: 600 }}>{role.display_name}</AlertTitle>
                                    {role.description}
                                </Alert>
                            ))
                        ) : (
                            <Typography sx={{ color: 'text.secondary' }}>No roles assigned</Typography>
                        )}
                    </Stack>
                </ContentCard>
            </Box>

            {/* participants: program and year level per semester */}
            {user.roles.some((role) => role.name === 'Participant') && (
                <EnrollmentHistory user={user} list={enrollments} semesters={semesters} programs={programs} yearLevels={yearLevels} />
            )}

            <ContentCard title="Activity Participation" sx={{ mb: 4 }}>
                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', md: 'repeat(3, 1fr)' } }}>
                    <MetricTile label="Activities Organized" value={organizedCount} color="primary" />
                    <MetricTile label="Eligible Activities" value={eligibleActivitiesCount} color="primary" />
                    <MetricTile label="Total Attendances" value={attendancesCount} color="primary" />
                </Box>
            </ContentCard>

            {organizedActivities.length > 0 && (
                <ContentCard title="Organized Activities">
                    <ActivityLinkList list={organizedActivities} detail={(activity) => activity.start_day} />
                </ContentCard>
            )}

            {/* The details-page modal hides the Program field; the user's current program is submitted unchanged. */}
        </>
    );
}
