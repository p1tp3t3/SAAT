import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { programsLabel, yearLevelsLabel } from '@/utils/format';
import { datesOf, registrationDiffers } from '@/utils/schedule';

/** A day's own status (each day has one): pending, active, completed or cancelled. */
const DAY_STATES = {
    pending: { label: 'Incoming', tone: 'info' },
    active: { label: 'Active', tone: 'success' },
    completed: { label: 'Completed', tone: 'secondary' },
    cancelled: { label: 'Cancelled', tone: 'error' },
};

const dayYearLevels = (day) => yearLevelsLabel(day.year_levels) || 'All Year Levels';

const dayState = (day) => DAY_STATES[day.status] ?? DAY_STATES.pending;

/**
 * The days an activity runs (ActivityResource `schedule`), each with its own time, as a table.
 * Attendance is taken on each day; when registration opens is shown if it differs between them. showLocation: a Location column (days held at different places);
 * showAudience: Programs and Year Levels columns (days with their own students). stackBelow: cards on narrow screens (DataTable).
 */
export default function ActivityScheduleTable({ list = [], showLocation = false, showAudience = false, stackBelow }) {
    // dates with several time slots: each is named ("Day 1 Morning")
    const severalSlots = datesOf(list).length < list.length;

    return (
        <DataTable
            bare
            numbered={false}
            size="small"
            columns={[
                {
                    key: 'day',
                    label: 'Day',
                    width: severalSlots ? 112 : 64,
                    sortValue: (day) => day.start_iso,
                    render: (day) => (severalSlots ? day.label : day.day),
                    cellSx: { fontWeight: 700, color: 'primary.main' },
                },
                { key: 'date', label: 'Date', render: (day) => day.date_display, cellSx: { whiteSpace: 'nowrap' } },
                {
                    key: 'time',
                    label: 'Time',
                    sortValue: (day) => day.start_iso?.slice(11, 16),
                    render: (day) => `${day.start_display} – ${day.end_display}`,
                    cellSx: { whiteSpace: 'nowrap' },
                },
                registrationDiffers(list) && {
                    key: 'opens',
                    label: 'Time In Opens',
                    sortValue: (day) => day.opens_iso?.slice(11, 16),
                    render: (day) => day.opens_display,
                    cellSx: { whiteSpace: 'nowrap' },
                },
                showAudience && { key: 'programs', label: 'Programs', sortValue: programsLabel, render: programsLabel, cellSx: { minWidth: 90 } },
                showAudience && { key: 'year_levels', label: 'Year Levels', sortValue: dayYearLevels, render: dayYearLevels, cellSx: { minWidth: 90 } },
                showLocation && { key: 'location', label: 'Location', render: (day) => day.location || 'Not specified', cellSx: { minWidth: 140 } },
                {
                    key: 'status',
                    label: 'Status',
                    render: (day) => {
                        const state = dayState(day);
                        return <StatusChip label={state.label} tone={state.tone} />;
                    },
                },
            ].filter(Boolean)}
            rows={list}
            getRowKey={(day) => day.slot}
            stackBelow={stackBelow}
            searchable={false}
            paginated={false}
            empty="No days scheduled."
        />
    );
}
