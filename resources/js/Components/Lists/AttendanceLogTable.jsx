import DataTable, { idNumberColumn } from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import StatusChip from '@/Components/Others/StatusChip';
import Link from '@mui/material/Link';

/**
 * Attendance time log on the activity details page. renderPhoto(row, "in" | "out") draws a photo cell;
 * onShowLocation(row): the distance is a link that shows where the student checked in. withKiosk: false for one kiosk's log.
 */
export default function AttendanceLogTable({
    list,
    geofenceEnabled,
    renderPhoto,
    onShowLocation,
    withKiosk = true,
    empty = 'No attendance logs have been recorded for this activity yet.',
}) {
    return (
        <DataTable
            bare
            columns={[
                idNumberColumn(),
                { key: 'name', label: 'Name', cellSx: { fontWeight: 500 } },
                { key: 'photo_in', label: 'Time In Photo', render: (row) => renderPhoto(row, 'in') },
                { key: 'photo_out', label: 'Time Out Photo', render: (row) => renderPhoto(row, 'out') },
                { key: 'email', label: 'Email' },
                { key: 'check_in_time', label: 'Time In' },
                { key: 'check_out_time', label: 'Time Out' },
                { key: 'status', label: 'Status', render: (row) => <StatusChip status={row.status || 'attended'} /> },
                ...(geofenceEnabled
                    ? [
                          {
                              key: 'distance',
                              label: 'Distance',
                              render: (row) =>
                                  onShowLocation && row.latitude !== null && row.longitude !== null ? (
                                      <Link component="button" type="button" underline="hover" onClick={() => onShowLocation(row)} sx={{ fontWeight: 600 }} title="Show on the map">
                                          {row.distance}
                                      </Link>
                                  ) : (
                                      row.distance
                                  ),
                          },
                      ]
                    : []),
                ...(withKiosk ? [kioskColumn] : []),
                { key: 'remarks', label: 'Remarks' },
            ]}
            rows={list}
            empty={empty}
        />
    );
}
