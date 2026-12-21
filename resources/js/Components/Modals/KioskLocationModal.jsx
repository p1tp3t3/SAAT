import { KIOSK_STATUS } from '@/Components/Lists/KioskTable';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { lazy, Suspense } from 'react';

// Leaflet is only loaded when the modal opens.
const GeofencePreview = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.GeofencePreview })));

/**
 * Where one kiosk is, close up, with the check-in area; or all of them (kiosks: the list, the ones with a location shown).
 * kiosk: one with a location, or null; place: { latitude, longitude, geofence_radius } or null. Closed when neither is given.
 */
export default function KioskLocationModal({ kiosk, kiosks = null, place, onClose }) {
    const located = (kiosks ?? []).filter((item) => item.location);

    return (
        <DialogShell show={Boolean(kiosk || kiosks)} onClose={onClose} maxWidth="md" dismissible labelledBy="kioskLocationTitle">
            <ModalHeader id="kioskLocationTitle" title={kiosk ? `Kiosk Location · ${kiosk.code}` : 'Kiosk Map'} onClose={onClose} />
            <ModalBody>
                {!kiosk && kiosks && (
                    <>
                        <Typography variant="body2" sx={{ pt: 2, mb: 1.5, color: 'text.secondary' }}>
                            {located.length
                                ? `${located.length} of ${kiosks.length} kiosk${kiosks.length === 1 ? '' : 's'} on the map: where each one's device last sent its location.`
                                : 'No kiosk has a location yet. A kiosk shows here once its device has started and sent where it is.'}
                        </Typography>
                        <Suspense fallback={<Box sx={{ height: 420, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                            <GeofencePreview latitude={place?.latitude} longitude={place?.longitude} radius={place?.geofence_radius} kiosks={located} className="h-[420px]" />
                        </Suspense>
                    </>
                )}
                {kiosk && (
                    <>
                        <Box sx={{ pt: 2, mb: 1.5, display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap' }}>
                            <StatusChip status={kiosk.status} {...KIOSK_STATUS[kiosk.status]} />
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                Located {kiosk.location.updated}
                                {kiosk.location.accuracy ? ` · ±${Math.round(kiosk.location.accuracy)} m` : ''}
                            </Typography>
                        </Box>
                        <Suspense fallback={<Box sx={{ height: 380, borderRadius: '5px', bgcolor: 'action.hover' }} />}>
                            <GeofencePreview
                                latitude={place?.latitude}
                                longitude={place?.longitude}
                                radius={place?.geofence_radius}
                                kiosks={[kiosk]}
                                focus={kiosk.location}
                                className="h-[380px]"
                            />
                        </Suspense>
                    </>
                )}
            </ModalBody>
        </DialogShell>
    );
}
