import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

/** A day's own status (each day has one): pending, active, completed or cancelled. */
const DAY_STATES = {
    pending: { label: 'Pending', tone: 'info' },
    active: { label: 'Active', tone: 'success' },
    completed: { label: 'Completed', tone: 'secondary' },
    cancelled: { label: 'Cancelled', tone: 'error' },
};

const dayState = (day) => DAY_STATES[day.status] ?? DAY_STATES.pending;

/**
 * The days an activity runs (ActivityResource `schedule`), each with its own time, as a table.
 * Attendance is taken on each day. showLocation: a Location column (days held at different places).
 */
export default function ActivityScheduleTable({ list = [], showLocation = false }) {
    return (
        <DataTable
            bare
            size="small"
            columns={[
                { key: 'day', label: 'Day', width: 64, cellSx: { fontWeight: 700, color: 'primary.main' } },
                { key: 'date', label: 'Date', render: (day) => day.date_display, cellSx: { whiteSpace: 'nowrap' } },
                {
                    key: 'time',
                    label: 'Time',
                    sortValue: (day) => day.start_iso?.slice(11, 16),
                    render: (day) => `${day.start_display} – ${day.end_display}`,
                    cellSx: { whiteSpace: 'nowrap' },
                },
                showLocation && { key: 'location', label: 'Location', render: (day) => day.location || 'Not specified', cellSx: { minWidth: 140 } },
                {
                    key: 'status',
                    label: 'Status',
                    align: 'right',
                    render: (day) => {
                        const state = dayState(day);
                        return <StatusChip label={state.label} tone={state.tone} />;
                    },
                },
            ]}
            rows={list}
            getRowKey={(day) => day.date}
            searchable={false}
            paginated={false}
            empty="No days scheduled."
        />
    );
}
