import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { KioskPin } from '@/Components/Others/StandbyKiosks';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Link from '@mui/material/Link';

export const KIOSK_STATUS = {
    active: { label: 'Active', tone: 'success' },
    offline: { label: 'In use · offline', tone: 'warning' },
    free: { label: 'Not in use', tone: 'secondary' },
};

/** An organizer's kiosks (Kiosk Management). onOpen(row): its code opens its attendance log (not for administrators). busy: a change is being saved; action: a button in the table's toolbar. */
export default function KioskTable({ list, busy, filter, onOpen, onLocate, onCopy, onDisconnect, onDelete }) {
    return (
        <DataTable
            columns={[
                {
                    key: 'code',
                    label: 'Kiosk Code',
                    render: (row) => (
                        // (the color of its pin on the maps)
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, fontWeight: 600, whiteSpace: 'nowrap' }}>
                            <KioskPin color={row.color} />{' '}
                            {onOpen ? (
                                <Link component="button" type="button" underline="hover" onClick={() => onOpen(row)} sx={{ fontWeight: 600 }} title="See its attendance log">
                                    {row.code}
                                </Link>
                            ) : (
                                row.code
                            )}
                        </Box>
                    ),
                },
                { key: 'handled_by', label: 'Handled By', render: (row) => <StackedCell primary={row.handled_by ?? '—'} secondary={row.handled_by_role} /> },
                { key: 'status', label: 'Status', render: (row) => <StatusChip status={row.status} {...KIOSK_STATUS[row.status]} /> },
                { key: 'today', label: 'Today', render: (row) => row.today || '—' },
                { key: 'last_seen', label: 'Last Online', sortable: false, render: (row) => (row.status === 'active' ? 'Now' : (row.last_seen ?? '—')) },
                { key: 'id', label: 'Added', render: (row) => <StackedCell primary={row.added_at} secondary={row.added_ago} /> },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (row) => (
                        <RowActions
                            actions={[
                                { label: 'View Attendance Log', icon: 'eye', hidden: !onOpen, onClick: () => onOpen(row) },
                                { label: row.location ? 'View Location' : 'No location yet', icon: 'location', disabled: !row.location, onClick: () => onLocate(row) },
                                { label: 'Copy Link', icon: 'copy', hidden: !onCopy || !row.url, onClick: () => onCopy(row) },
                                { label: 'Disconnect', icon: 'x', danger: true, disabled: busy, hidden: row.status === 'free', onClick: () => onDisconnect(row) },
                                {
                                    label: row.has_records ? 'It has attendance, so it is kept' : 'Delete',
                                    icon: 'trash',
                                    danger: true,
                                    disabled: busy || row.has_records,
                                    hidden: !onDelete || row.status !== 'free' || !row.own,
                                    onClick: () => onDelete(row),
                                },
                            ]}
                        />
                    ),
                },
            ]}
            rows={list}
            filter={filter}
            searchPlaceholder="Search kiosks..."
            empty="No kiosk yet. Add one to show students a QR code at your activities."
        />
    );
}
