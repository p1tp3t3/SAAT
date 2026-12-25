import AnalyticsOverview from '@/Components/Analytics/AnalyticsOverview';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import BackButton from '@/Components/Buttons/BackButton';
import RowActions from '@/Components/Buttons/RowActions';
import DetailGrid from '@/Components/Cards/DetailGrid';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { ProgramFormModal } from '@/Components/Modals/ProgramModals';
import ContentCard from '@/Components/Others/ContentCard';
import Icon from '@/Components/Others/Icon';
import { UserAvatar } from '@/Components/Others/UserMenu';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import Alert from '@mui/material/Alert';
import Paper from '@mui/material/Paper';
import Box from '@mui/material/Box';
import Chip from '@mui/material/Chip';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

/**
 * A program: its details, how many students it has (by year level in the current semester), its program heads, its
 * students, the activities open to it and the analytics of its attendance. Administrators can edit it here; activity organizers only view it.
 */
export default function Show({ program, yearLevels, sections = [], programHead = null, students, activities, analytics, canManage = false }) {
    const [editing, setEditing] = useState(false);
    const [tab, setTab] = useState('overview');

    return (
        <>
            <PageMeta title={`${program.abbreviation} - Program`} />
            <PageHeader
                title={program.program_name}
                subtitle={program.abbreviation}
                action={
                    <Stack direction="row" spacing={1.5}>
                        <BackButton href={route('programs.index', program.archived ? { view: 'archived' } : {})} />
                        {canManage && !program.archived && (
                            <PrimaryButton startIcon={<Icon name="pencil" className="h-4 w-4" />} onClick={() => setEditing(true)}>
                                Edit Program
                            </PrimaryButton>
                        )}
                    </Stack>
                }
            />

            {program.archived && (
                <Alert severity="warning" sx={{ mb: 3 }}>
                    Archived on {program.archived_on}: kept for the records that use it, and no longer offered for new accounts or activities.
                </Alert>
            )}

            <Tabs
                value={tab}
                onChange={(event, value) => setTab(value)}
                aria-label="Program"
                sx={{ mb: 3, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
            >
                <Tab value="overview" label="Overview" />
                <Tab value="students" label="Students" />
                {/* (not for administrators: they see no activities nor attendance) */}
                {activities && <Tab value="activities" label="Activities" />}
                {analytics && <Tab value="analytics" label="Analytics" />}
            </Tabs>

            {tab === 'overview' && (
                <>
                    {/* its program head (one per program): opens their profile */}
                    <Paper
                        {...(programHead?.profile_url ? { component: Link, href: programHead.profile_url, title: 'View profile' } : {})}
                        sx={{
                            mb: 3,
                            px: 3,
                            py: 2,
                            boxShadow: 3,
                            display: 'flex',
                            alignItems: 'center',
                            gap: 2,
                            color: 'inherit',
                            textDecoration: 'none',
                            ...(programHead?.profile_url && { '&:hover': { bgcolor: 'action.hover' }, '&:hover .head-name': { color: 'primary.main' } }),
                        }}
                    >
                        {programHead ? (
                            <>
                                <UserAvatar user={programHead} size={40} />
                                <Box sx={{ minWidth: 0, flex: 1 }}>
                                    <Typography variant="caption" sx={{ color: 'text.secondary', display: 'block' }}>
                                        Program Head
                                    </Typography>
                                    <Typography className="head-name" sx={{ fontWeight: 600 }} noWrap>
                                        {programHead.name}
                                    </Typography>
                                </Box>
                                {programHead.profile_url && <Icon name="chevronRight" className="h-5 w-5" />}
                            </>
                        ) : (
                            <Typography sx={{ color: 'text.secondary' }}>No program head is assigned to this program.</Typography>
                        )}
                    </Paper>

                    <Box sx={{ mb: 3, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', md: 'repeat(2, 1fr)' } }}>
                        <ContentCard title="Program Information">
                            <DetailGrid
                                columns={1}
                                items={[
                                    { label: 'Status', value: <StatusChip status={program.archived ? 'archived' : 'active'} label={program.archived ? 'Archived' : 'In use'} /> },
                                    { label: 'Created', value: program.created_on ?? '—' },
                                    { label: 'Last Updated', value: program.updated_on ?? '—' },
                                ]}
                            />
                        </ContentCard>

                        <ContentCard title={sections.length ? 'Students by Year Level and Section' : 'Students by Year Level'} subtitle="In the current semester">
                            <Stack spacing={1.25}>
                                {yearLevels.map((year) => {
                                    const own = sections.filter((section) => section.year_level === year.level);
                                    return (
                                        <Box key={year.label}>
                                            <Box sx={{ display: 'flex', justifyContent: 'space-between', gap: 2 }}>
                                                <Typography sx={{ color: year.level ? 'text.primary' : 'text.secondary' }}>{year.label}</Typography>
                                                <Typography sx={{ fontWeight: 700 }}>{year.count}</Typography>
                                            </Box>
                                            {/* a program divided into sections: how many are in each */}
                                            {own.length > 0 && (
                                                <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.75, mt: 0.5 }}>
                                                    {own.map((section) => (
                                                        <Chip
                                                            key={section.id}
                                                            size="small"
                                                            variant="outlined"
                                                            label={`Section ${section.name}${section.archived ? ' (archived)' : ''}: ${section.count}`}
                                                        />
                                                    ))}
                                                </Box>
                                            )}
                                        </Box>
                                    );
                                })}
                            </Stack>
                        </ContentCard>
                    </Box>
                </>
            )}

            {tab === 'students' && (
                <DataTable
                    title="Students"
                    columns={[
                        { key: 'name', label: 'Student', render: (student) => <StackedCell primary={student.name} secondary={student.email} /> },
                        { key: 'id_number', label: 'ID Number', render: (student) => student.id_number ?? '—' },
                        {
                            key: 'year_level',
                            label: 'Year Level',
                            render: (student) =>
                                student.year_level_label ? [student.year_level_label, student.section && `Section ${student.section}`].filter(Boolean).join(' · ') : 'Not enrolled',
                        },
                        canManage && {
                            key: 'actions',
                            label: 'Actions',
                            render: (student) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('students.profile', student.id) }]} />,
                        },
                    ].filter(Boolean)}
                    rows={students}
                    searchPlaceholder="Search students..."
                    empty="No students are in this program."
                />
            )}

            {tab === 'activities' && activities && (
                <DataTable
                    title="Activities"
                    columns={[
                        {
                            key: 'title',
                            label: 'Activity',
                            render: (series) => <StackedCell primary={series.title} secondary={series.organizer ? `by ${series.organizer.name}` : null} />,
                        },
                        // the schedules open to this program
                        { key: 'schedules_count', label: 'Schedules' },
                        // of its schedule running now, else the next one, else the last one
                        {
                            key: 'status',
                            label: 'Status',
                            sortValue: (series) => series.schedule?.status ?? '',
                            render: (series) => (series.schedule ? <StatusChip status={series.schedule.status} /> : '—'),
                        },
                        {
                            key: 'actions',
                            label: 'Actions',
                            render: (series) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('activities.series.show', series.id) }]} />,
                        },
                    ]}
                    rows={activities}
                    searchPlaceholder="Search activities..."
                    empty="No activities are open to this program."
                />
            )}

            {tab === 'analytics' && analytics && (
                <AnalyticsOverview {...analytics} showPrograms={false} studentHref={(student) => route('students.profile', { user: student.id, tab: 'analytics' })} />
            )}

            {canManage && <ProgramFormModal show={editing} program={program} onClose={() => setEditing(false)} />}
        </>
    );
}
