import PageMeta from '@/Components/Others/PageMeta';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import { TermPicker, pickFilters } from '@/Components/Inputs/ProgramPicker';
import ActivityCalendar from '@/Components/Lists/ActivityCalendar';
import ActivityTable from '@/Components/Lists/ActivityTable';
import { ActivityListModal, DeleteActivityModal } from '@/Components/Modals/ActivityModals';
import FlashMessages from '@/Components/Others/FlashMessages';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import { useState } from 'react';

export default function Index({ activities, scheduleActivities, programs, legend = [], view = 'active', archivedCount = 0, schoolYears, selectedSchoolYear, selectedSemester }) {
    const { errors, auth } = usePage().props;
    // Reopen the create modal when the server rejected a submission.
    const [modal, setModal] = useState(() => (Object.keys(errors).length ? { activity: null } : null));
    const [deleting, setDeleting] = useState(null);
    // list or calendar, kept in the address (?display=calendar) so a reload or the back button keeps it
    const [display, setDisplay] = useState(() =>
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('display') === 'calendar' ? 'calendar' : 'list',
    );
    // the School Year / Semester dropdowns, inside the table (or the calendar's header)
    const termFilter = <TermPicker schoolYears={schoolYears} selectedSchoolYear={selectedSchoolYear} selectedSemester={selectedSemester} />;
    const changeDisplay = (_, value) => {
        if (!value) return;
        setDisplay(value);
        const url = new URL(window.location.href);
        if (value === 'calendar') url.searchParams.set('display', 'calendar');
        else url.searchParams.delete('display');
        window.history.replaceState(window.history.state, '', url);
    };

    return (
        <>
            <PageMeta title="Activity Management" />
            <PageHeader
                title="Activity Management"
                subtitle="Manage all school activities and events"
                action={
                    <PrimaryButton size="large" startIcon={<Icon name="plus" className="h-5 w-5" />} onClick={() => setModal({ activity: null })}>
                        Create Activity
                    </PrimaryButton>
                }
            />

            <FlashMessages keys={['success']} />

            {/* the activities in use, or the archived ones (kept for their attendance records) */}
            {/* the activities in use or the archived ones; shown as a list or on a calendar */}
            <Box sx={{ mb: 2, display: 'flex', alignItems: 'center', gap: 2, flexWrap: 'wrap', borderBottom: 1, borderColor: 'divider' }}>
                <Tabs
                    value={view}
                    // the other filters (school year, semester, list or calendar) stay
                    onChange={(event, value) => pickFilters({ view: value === 'archived' ? 'archived' : '' })}
                    aria-label="Activities"
                    sx={{ flex: 1, minWidth: 0, '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
                >
                    <Tab value="active" label="Activities" />
                    <Tab value="archived" label={`Archived (${archivedCount})`} />
                </Tabs>
                <ToggleButtonGroup
                    value={display}
                    exclusive
                    onChange={changeDisplay}
                    size="small"
                    aria-label="Show activities as"
                    sx={{ mb: 1, '& .MuiToggleButton-root': { textTransform: 'none', fontWeight: 600, gap: 0.75, px: 1.5 } }}
                >
                    <ToggleButton value="list" aria-label="List view">
                        <Icon name="list" className="h-4 w-4" /> List
                    </ToggleButton>
                    <ToggleButton value="calendar" aria-label="Calendar view">
                        <Icon name="calendar" className="h-4 w-4" /> Calendar
                    </ToggleButton>
                </ToggleButtonGroup>
            </Box>

            {display === 'calendar' ? (
                <ActivityCalendar list={activities} legend={legend} filter={termFilter} onPickDate={view === 'archived' ? null : (date) => setModal({ activity: null, date })} />
            ) : (
                <ActivityTable
                    list={activities}
                    archived={view === 'archived'}
                    showAttended={!auth?.user?.is_admin}
                    filter={termFilter}
                    onEdit={(activity) => setModal({ activity })}
                    onDelete={setDeleting}
                />
            )}

            <ActivityListModal
                show={!!modal}
                onClose={() => setModal(null)}
                activity={modal?.activity ?? null}
                initialDate={modal?.date ?? null}
                programs={programs}
                scheduleActivities={scheduleActivities}
            />
            <DeleteActivityModal activity={deleting} onClose={() => setDeleting(null)} />
        </>
    );
}
