import { KIOSK_STATUS } from '@/Components/Cards/KiosksCard';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { lazy, Suspense } from 'react';

// Leaflet is only loaded when the modal opens.
const GeofencePreview = lazy(() => import('@/Components/Others/GeofenceMap').then((module) => ({ default: module.GeofencePreview })));

/** Where one kiosk is, close up, with the check-in area. kiosk: one of useKiosks with a location, or null (closed); place: { latitude, longitude, geofence_radius }. */
export default function KioskLocationModal({ kiosk, place, onClose }) {
    return (
        <DialogShell show={Boolean(kiosk)} onClose={onClose} maxWidth="md" dismissible labelledBy="kioskLocationTitle">
            <ModalHeader id="kioskLocationTitle" title={kiosk ? `Kiosk Location · ${kiosk.code}` : 'Kiosk Location'} onClose={onClose} />
            <ModalBody>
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
