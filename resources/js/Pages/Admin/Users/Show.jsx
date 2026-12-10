import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import DetailGrid from '@/Components/Cards/DetailGrid';
import MetricTile from '@/Components/Cards/MetricTile';
import ActivityLinkList from '@/Components/Lists/ActivityLinkList';
import EnrollmentHistory from '@/Components/Lists/EnrollmentHistory';
import ContentCard from '@/Components/Others/ContentCard';
import FlashMessages from '@/Components/Others/FlashMessages';
import PageHeader from '@/Components/Others/PageHeader';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Chip from '@mui/material/Chip';
import Divider from '@mui/material/Divider';
import Typography from '@mui/material/Typography';

/**
 * A user's details page (participants and program heads): one profile card (photo, name, role, and a program head's
 * programs), then the numbers that fit their role, a student's enrollment history and the activities they organized.
 */
export default function Show({
    user,
    organizedCount,
    organizedActivities,
    eligibleActivitiesCount,
    attendancesCount,
    headedPrograms = [],
    programs,
    enrollments,
    semesters,
    yearLevels,
}) {
    const isParticipant = user.roles.some((role) => role.name === 'Participant');
    const isHead = user.roles.some((role) => role.name === 'Program Head');

    const metrics = isParticipant
        ? [
              { label: 'Eligible Activities', value: eligibleActivitiesCount },
              { label: 'Total Attendances', value: attendancesCount },
          ]
        : [{ label: 'Activities Organized', value: organizedCount }, ...(isHead ? [{ label: 'Programs Handled', value: headedPrograms.length }] : [])];

    return (
        <>
            <PageMeta title={user.name} />
            <PageHeader title={user.name} subtitle={user.email} action={<BackButton href={route('admin.users.index')} />} />

            <FlashMessages keys={['success']} />

            <ContentCard sx={{ mb: 3 }}>
                <Box sx={{ display: 'flex', gap: 3, alignItems: { xs: 'flex-start', md: 'center' }, flexDirection: { xs: 'column', md: 'row' } }}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 2, minWidth: 0, flex: 1 }}>
                        <UserAvatar user={user} size={72} />
                        <Box sx={{ minWidth: 0 }}>
                            <Typography variant="h6" sx={{ fontWeight: 700, lineHeight: 1.3 }} noWrap>
                                {user.name}
                            </Typography>
                            <Typography variant="body2" sx={{ color: 'text.secondary' }} noWrap>
                                {user.email}
                                {user.id_number ? ` · ${user.id_number}` : ''}
                            </Typography>
                            <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.75, mt: 1 }}>
                                {user.roles.map((role) => (
                                    <Chip key={role.id} size="small" color="primary" label={role.display_name} title={role.description} />
                                ))}
                                {isParticipant && user.program && <Chip size="small" variant="outlined" label={user.program.abbreviation} title={user.program.program_name} />}
                                {isParticipant && user.year_level_label && <Chip size="small" variant="outlined" label={user.year_level_label} />}
                            </Box>
                        </Box>
                    </Box>
                    <Box sx={{ minWidth: { md: 260 } }}>
                        <DetailGrid
                            columns={2}
                            items={[
                                { label: 'Joined', value: user.joined },
                                { label: 'Last Updated', value: user.updated },
                            ]}
                        />
                    </Box>
                </Box>

                {isHead && (
                    <>
                        <Divider sx={{ my: 2.5 }} />
                        <Typography variant="body2" sx={{ fontWeight: 600, mb: 1 }}>
                            Programs Handled ({headedPrograms.length})
                        </Typography>
                        {headedPrograms.length ? (
                            <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1 }}>
                                {headedPrograms.map((program) => (
                                    <Chip
                                        key={program.id}
                                        component={Link}
                                        href={program.url}
                                        clickable
                                        variant="outlined"
                                        color="primary"
                                        label={`${program.abbreviation} · ${program.program_name}`}
                                    />
                                ))}
                            </Box>
                        ) : (
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                Not assigned to a program yet.
                            </Typography>
                        )}
                    </>
                )}
            </ContentCard>

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: `repeat(${metrics.length}, 1fr)` } }}>
                {metrics.map((metric) => (
                    <MetricTile key={metric.label} label={metric.label} value={metric.value} color="primary" />
                ))}
            </Box>

            {/* participants: program and year level per semester */}
            {isParticipant && <EnrollmentHistory user={user} list={enrollments} semesters={semesters} programs={programs} yearLevels={yearLevels} />}

            {organizedActivities.length > 0 && (
                <ContentCard title="Organized Activities">
                    <ActivityLinkList list={organizedActivities} detail={(activity) => activity.start_day} />
                </ContentCard>
            )}
        </>
    );
}
