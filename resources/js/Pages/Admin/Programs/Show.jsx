import BackButton from '@/Components/Buttons/BackButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import RowActions from '@/Components/Buttons/RowActions';
import DetailGrid from '@/Components/Cards/DetailGrid';
import StatCard from '@/Components/Cards/StatCard';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { ProgramFormModal } from '@/Components/Modals/ProgramModals';
import ContentCard from '@/Components/Others/ContentCard';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import Alert from '@mui/material/Alert';
import Avatar from '@mui/material/Avatar';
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
 * students and the activities open to it. Administrators can edit it here; activity organizers only view it.
 */
export default function Show({ program, stats, yearLevels, programHead = null, students, activities, canManage = false }) {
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
                        <BackButton href={route('admin.programs.index', program.archived ? { view: 'archived' } : {})} />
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
                <Tab value="students" label={`Students (${stats.students})`} />
                <Tab value="activities" label={`Activities (${stats.activities})`} />
            </Tabs>

            {tab === 'overview' && (
                <>
                    {/* its program head (one per program), with every program they handle */}
                    <ContentCard title="Program Head" sx={{ mb: 3 }}>
                        {programHead ? (
                            <Box sx={{ display: 'flex', alignItems: { xs: 'flex-start', sm: 'center' }, gap: 2, flexDirection: { xs: 'column', sm: 'row' } }}>
                                <Box
                                    {...(programHead.profile_url ? { component: Link, href: programHead.profile_url, title: 'View profile' } : {})}
                                    sx={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 1.5,
                                        minWidth: 0,
                                        flex: 1,
                                        color: 'inherit',
                                        textDecoration: 'none',
                                        borderRadius: '5px',
                                        ...(programHead.profile_url && { m: -1, p: 1, '&:hover': { bgcolor: 'action.hover' }, '&:hover .head-name': { color: 'primary.main' } }),
                                    }}
                                >
                                    <Avatar sx={{ width: 44, height: 44, bgcolor: 'primary.main', fontSize: '0.9375rem', fontWeight: 700 }}>
                                        {programHead.name
                                            .split(' ')
                                            .filter(Boolean)
                                            .slice(0, 2)
                                            .map((part) => part[0])
                                            .join('')
                                            .toUpperCase()}
                                    </Avatar>
                                    <Box sx={{ minWidth: 0 }}>
                                        <Typography className="head-name" sx={{ fontWeight: 600 }} noWrap>
                                            {programHead.name}
                                        </Typography>
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }} noWrap>
                                            {programHead.email}
                                        </Typography>
                                    </Box>
                                </Box>
                                <Box sx={{ minWidth: 0 }}>
                                    <Typography variant="caption" sx={{ color: 'text.secondary', display: 'block', mb: 0.5 }}>
                                        Programs handled ({programHead.programs.length})
                                    </Typography>
                                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.75 }}>
                                        {programHead.programs.map((headed) => (
                                            <Chip
                                                key={headed.id}
                                                size="small"
                                                label={headed.abbreviation}
                                                title={headed.program_name}
                                                color={headed.id === program.id ? 'primary' : 'default'}
                                                variant={headed.id === program.id ? 'filled' : 'outlined'}
                                            />
                                        ))}
                                    </Box>
                                </Box>
                            </Box>
                        ) : (
                            <Typography sx={{ color: 'text.secondary' }}>No program head is assigned to this program.</Typography>
                        )}
                    </ContentCard>

                    <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' } }}>
                        <StatCard label="Students" value={stats.students} icon="users" description="Students (participants) in this program." onClick={() => setTab('students')} />
                        <StatCard
                            label="Activities"
                            value={stats.activities}
                            icon="calendar"
                            description={`Activities open to this program, for all programs or chosen for it (${stats.schedules} schedules).`}
                            onClick={() => setTab('activities')}
                        />
                    </Box>

                    <Box sx={{ mb: 3, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', md: 'repeat(2, 1fr)' } }}>
                        <ContentCard title="Program Information">
                            <DetailGrid
                                columns={1}
                                items={[
                                    { label: 'Program', value: program.program_name },
                                    { label: 'Abbreviation', value: program.abbreviation },
                                    { label: 'Status', value: <StatusChip status={program.archived ? 'archived' : 'active'} label={program.archived ? 'Archived' : 'In use'} /> },
                                    { label: 'Created', value: program.created_on ?? '—' },
                                    { label: 'Last Updated', value: program.updated_on ?? '—' },
                                ]}
                            />
                        </ContentCard>

                        <ContentCard title="Students by Year Level" subtitle="In the current semester">
                            <Stack spacing={1.25}>
                                {yearLevels.map((year) => (
                                    <Box key={year.label} sx={{ display: 'flex', justifyContent: 'space-between', gap: 2 }}>
                                        <Typography sx={{ color: year.level ? 'text.primary' : 'text.secondary' }}>{year.label}</Typography>
                                        <Typography sx={{ fontWeight: 700 }}>{year.count}</Typography>
                                    </Box>
                                ))}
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
                        { key: 'year_level', label: 'Year Level', render: (student) => student.year_level_label ?? 'Not enrolled' },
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

            {tab === 'activities' && (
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
                            render: (series) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('admin.activities.series.show', series.id) }]} />,
                        },
                    ]}
                    rows={activities}
                    searchPlaceholder="Search activities..."
                    empty="No activities are open to this program."
                />
            )}

            {canManage && <ProgramFormModal show={editing} program={program} onClose={() => setEditing(false)} />}
        </>
    );
}
