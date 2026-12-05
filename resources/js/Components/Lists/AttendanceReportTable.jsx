import DataTable from '@/Components/Lists/DataTable';
import { PhotoThumb } from '@/Components/Modals/PhotoModal';
import StatusChip from '@/Components/Others/StatusChip';
import Typography from '@mui/material/Typography';

/**
 * Attendance records report. onPhoto(photo) opens the photo viewer.
 */
export default function AttendanceReportTable({ list, onPhoto, empty, filter }) {
    const photoCell = (row) => {
        if (!row.has_photo) {
            return (
                <Typography sx={{ color: 'text.secondary' }} variant="caption">
                    No photo
                </Typography>
            );
        }

        const url = route('admin.activities.attendance.photo', [row.activity_id, row.id]);

        return (
            <PhotoThumb
                url={url}
                alt={`Captured photo for ${row.participant}`}
                onOpen={() => onPhoto({ url, participant: row.participant, activity: row.activity, time: row.check_in })}
            />
        );
    };

    return (
        <DataTable
            filter={filter}
            rows={list}
            searchPlaceholder="Search attendance..."
            empty={empty}
            columns={[
                { key: 'activity', label: 'Activity', cellSx: { fontWeight: 500 } },
                { key: 'participant', label: 'Participant' },
                { key: 'photo', label: 'Photo', render: photoCell },
                { key: 'check_in', label: 'Check-in' },
                { key: 'check_out', label: 'Check-out' },
                { key: 'status', label: 'Status', render: (row) => (row.status ? <StatusChip status={row.status} /> : '—') },
                { key: 'program', label: 'Program' },
                { key: 'distance', label: 'Distance' },
                { key: 'method', label: 'Method' },
            ]}
        />
    );
}
