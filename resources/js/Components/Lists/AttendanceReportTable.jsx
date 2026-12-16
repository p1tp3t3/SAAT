import DataTable, { idNumberColumn } from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import { PhotoThumb } from '@/Components/Modals/PhotoModal';
import StatusChip from '@/Components/Others/StatusChip';
import Typography from '@mui/material/Typography';

/**
 * Attendance records report, with the Time In and Time Out photos. onPhoto(photo) opens the photo viewer.
 */
export default function AttendanceReportTable({ list, onPhoto, ...props }) {
    const photoCell = (row, type) => {
        const out = type === 'out';

        if (!(out ? row.has_photo_out : row.has_photo)) {
            return (
                <Typography sx={{ color: 'text.secondary' }} variant="caption">
                    No photo
                </Typography>
            );
        }

        const url = route('admin.activities.attendance.photo', [row.activity_id, row.id, ...(out ? ['out'] : [])]);
        const label = out ? 'Time Out' : 'Time In';

        return (
            <PhotoThumb
                url={url}
                alt={`${label} photo of ${row.participant}`}
                onOpen={() => onPhoto({ url, participant: row.participant, activity: row.activity, capture: label, time: out ? row.check_out : row.check_in })}
            />
        );
    };

    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search attendance..."
            columns={[
                { key: 'activity', label: 'Activity', cellSx: { fontWeight: 500 } },
                idNumberColumn(),
                { key: 'participant', label: 'Participant' },
                { key: 'photo_in', label: 'Time In Photo', render: (row) => photoCell(row, 'in') },
                { key: 'check_in', label: 'Time In' },
                { key: 'photo_out', label: 'Time Out Photo', render: (row) => photoCell(row, 'out') },
                { key: 'check_out', label: 'Time Out' },
                kioskColumn,
                { key: 'status', label: 'Status', render: (row) => (row.status ? <StatusChip status={row.status} /> : '—') },
                { key: 'program', label: 'Program' },
            ]}
            {...props}
        />
    );
}
