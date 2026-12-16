import ActionButton from '@/Components/Buttons/ActionButton';
import DataTable, { StackedCell, idNumberColumn } from '@/Components/Lists/DataTable';
import { PhotoThumb } from '@/Components/Modals/PhotoModal';
import StatusChip from '@/Components/Others/StatusChip';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';

const STATUS = {
    pending: { label: 'Pending', tone: 'warning' },
    approved: { label: 'Approved', tone: 'success' },
    rejected: { label: 'Rejected', tone: 'error' },
};

/** The attendance sent at the kiosk by ID number. busy: the id of the request being approved; filter: a control before the search box. */
export default function AttendanceRequestTable({ list, filter, empty, busy, onPhoto, onApprove, onReject }) {
    return (
        <DataTable
            columns={[
                { key: 'photo', label: 'Photo', sortable: false, render: (row) => <PhotoThumb url={row.photo_url} alt={`Photo of ${row.name}`} onOpen={() => onPhoto(row)} /> },
                idNumberColumn(),
                { key: 'name', label: 'Student', render: (row) => <StackedCell primary={row.name} secondary={row.program} /> },
                { key: 'activity', label: 'Activity', render: (row) => <StackedCell primary={row.activity} secondary={[row.day, row.kiosk].filter(Boolean).join(' · ')} /> },
                {
                    key: 'submitted_order',
                    label: 'Submitted',
                    render: (row) => (
                        <StackedCell primary={`${row.mode} · ${row.submitted_at}`} secondary={row.received_at ? `Kiosk was offline, received ${row.received_at}` : null} />
                    ),
                },
                {
                    key: 'status',
                    label: 'Status',
                    render: (row) => (
                        <>
                            <StatusChip status={row.status} {...STATUS[row.status]} />
                            {row.reason && (
                                <Typography variant="caption" component="div" sx={{ color: 'text.secondary', mt: 0.5, maxWidth: 240, overflowWrap: 'anywhere' }}>
                                    {row.reason}
                                </Typography>
                            )}
                        </>
                    ),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (row) =>
                        row.status === 'pending' ? (
                            <Stack direction="row" spacing={1}>
                                <ActionButton color="success" loading={busy === row.id} disabled={Boolean(busy)} onClick={() => onApprove(row)}>
                                    Approve
                                </ActionButton>
                                <ActionButton color="error" disabled={Boolean(busy)} onClick={() => onReject(row)}>
                                    Reject
                                </ActionButton>
                            </Stack>
                        ) : (
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                {row.reviewed_by ? `By ${row.reviewed_by}` : '—'}
                            </Typography>
                        ),
                },
            ]}
            rows={list}
            filter={filter}
            searchPlaceholder="Search requests..."
            empty={empty}
        />
    );
}
