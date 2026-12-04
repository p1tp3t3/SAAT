import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { lazy, Suspense } from 'react';

// Leaflet is only loaded when the modal opens.
const LiveLocationMap = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.LiveLocationMap })));

/**
 * Where a participant checked in, on a map with the check-in area of that day (each day can be held somewhere
 * else). record: a row of the attendance log ({ name, latitude, longitude, accuracy, distance, check_in_time, date });
 * day: that day of the activity's schedule ({ latitude, longitude, geofence_radius, location, date_display }).
 */
export default function CheckInLocationModal({ record, day, onClose }) {
    const open = Boolean(record);
    const me = record ? { lat: Number(record.latitude), lng: Number(record.longitude), accuracy: record.accuracy === null ? NaN : Number(record.accuracy) } : null;
    const site = day?.latitude !== null && day?.latitude !== undefined ? { lat: Number(day.latitude), lng: Number(day.longitude) } : null;

    const details = record
        ? [
              ['Distance from the venue', record.distance],
              ['GPS accuracy', record.accuracy === null ? '—' : `±${Math.round(Number(record.accuracy))} m`],
              ['Time In', record.check_in_time],
              ['Venue', [day?.location, day?.date_display].filter(Boolean).join(' · ') || '—'],
          ]
        : [];

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="md" dismissible labelledBy="checkInLocationTitle">
            <ModalHeader id="checkInLocationTitle" title={record ? `Check-in Location · ${record.name}` : 'Check-in Location'} onClose={onClose} />
            <ModalBody>
                <Box sx={{ mb: 2, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                    {details.map(([label, value]) => (
                        <Box key={label} sx={{ minWidth: 0 }}>
                            <Typography variant="caption" sx={{ color: 'text.secondary', fontWeight: 600, textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                                {label}
                            </Typography>
                            <Typography sx={{ fontWeight: 500, overflowWrap: 'anywhere' }}>{value}</Typography>
                        </Box>
                    ))}
                </Box>
                {open && (
                    <Suspense fallback={<Box sx={{ height: 380, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                        <LiveLocationMap
                            site={site}
                            radius={day?.geofence_radius ?? 100}
                            me={me}
                            siteLabel={day?.location || 'Activity venue'}
                            meLabel={`${record.name} checked in here`}
                            className="h-[380px]"
                        />
                    </Suspense>
                )}
                <Typography variant="caption" component="p" sx={{ mt: 1, color: 'text.secondary' }}>
                    The blue circle is the check-in area; the dot is where the participant's phone placed them, with its GPS accuracy around it.
                </Typography>
            </ModalBody>
        </DialogShell>
    );
}
